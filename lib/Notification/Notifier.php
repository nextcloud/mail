<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Notification;

use OCA\Mail\AppInfo\Application;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Listener\NewMessageNotificationListener;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\AlreadyProcessedException;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

class Notifier implements INotifier {
	private IFactory $factory;
	private IURLGenerator $url;

	public function __construct(
		IFactory $factory,
		IURLGenerator $url,
		private MessageMapper $messageMapper,
		private MailboxMapper $mailboxMapper,
	) {
		$this->factory = $factory;
		$this->url = $url;
	}

	#[\Override]
	public function getID(): string {
		return Application::APP_ID;
	}

	/**
	 * Human-readable name describing the notifier
	 * @return string
	 */
	#[\Override]
	public function getName(): string {
		return $this->factory->get(Application::APP_ID)->t('Mail');
	}

	#[\Override]
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			// Not my app => throw
			throw new UnknownNotificationException();
		}

		// Read the language from the notification
		$l = $this->factory->get(Application::APP_ID, $languageCode);

		switch ($notification->getSubject()) {
			// Deal with known subjects
			case 'quota_depleted':
				$parameters = $notification->getSubjectParameters();
				$notification->setRichSubject($l->t('You are reaching your mailbox quota limit for {account_email}'), [
					'account_email' => [
						'type' => 'highlight',
						'id' => $parameters['id'],
						'name' => $parameters['account_email']
					]
				]);
				$messageParameters = $notification->getMessageParameters();
				$notification->setRichMessage($l->t('You are currently using {percentage} of your mailbox storage. Please make some space by deleting unneeded emails.'),
					[
						'percentage' => [
							'type' => 'highlight',
							'id' => $messageParameters['id'],
							'name' => (string)$messageParameters['quota_percentage'] . '%',
						]
					]);
				break;
			case 'account_delegation':
				$notification->setIcon($this->url->getAbsoluteURL(
					$this->url->linkTo('mail', 'img/delegation.svg')
				));
				$parameters = $notification->getSubjectParameters();
				$messageParameters = $notification->getMessageParameters();
				$delegated = $messageParameters['delegated'];
				if ($delegated) {
					$notification->setRichSubject($l->t('{account_email} has been delegated to you'), [
						'account_email' => [
							'type' => 'highlight',
							'id' => (string)$parameters['id'],
							'name' => $parameters['account_email']
						]
					]);
					$notification->setRichMessage($l->t('{user} delegated {account} to you'),
						[
							'user' => [
								'type' => 'user',
								'id' => $messageParameters['current_user_id'],
								'name' => $messageParameters['current_user_display_name'],
							],
							'account' => [
								'type' => 'highlight',
								'id' => (string)$messageParameters['id'],
								'name' => $messageParameters['account_email']
							]
						]);
				} else {
					$notification->setRichSubject($l->t('{account_email} is no longer delegated to you'), [
						'account_email' => [
							'type' => 'highlight',
							'id' => (string)$parameters['id'],
							'name' => $parameters['account_email']
						]
					]);
					$notification->setRichMessage($l->t('{user} revoked delegation for {account}'),
						[
							'user' => [
								'type' => 'user',
								'id' => $messageParameters['current_user_id'],
								'name' => $messageParameters['current_user_display_name'],
							],
							'account' => [
								'type' => 'highlight',
								'id' => (string)$messageParameters['id'],
								'name' => $messageParameters['account_email']
							]
						]);
				}

				break;
			case NewMessageNotificationListener::SUBJECT_MESSAGE:
				$this->prepareNewMessage($notification, $l);
				break;
			case NewMessageNotificationListener::SUBJECT_SUMMARY:
				$this->prepareNewMessages($notification, $l);
				break;
			default:
				throw new UnknownNotificationException();
		}

		return $notification;
	}

	/**
	 * @throws AlreadyProcessedException
	 */
	private function prepareNewMessage(INotification $notification, IL10N $l): void {
		try {
			$message = $this->messageMapper->findByUserId($notification->getUser(), (int)$notification->getObjectId());
		} catch (DoesNotExistException) {
			throw new AlreadyProcessedException();
		}
		// Also covers mail read or moved in another client, as sync updates the cached flags
		if ($message->getFlagSeen() === true) {
			throw new AlreadyProcessedException();
		}
		try {
			$mailbox = $this->mailboxMapper->findById($message->getMailboxId());
		} catch (DoesNotExistException) {
			throw new AlreadyProcessedException();
		}

		$from = $message->getFrom()->first();
		$sender = [
			'type' => 'highlight',
			'id' => (string)$message->getId(),
			'name' => $from?->getLabel() ?: $l->t('Unknown sender'),
		];
		$notification->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'mail-dark.svg')));
		if ($mailbox->isInbox()) {
			$notification->setRichSubject($l->t('New message from {sender}'), ['sender' => $sender]);
		} else {
			$notification->setRichSubject($l->t('New message from {sender} in {mailbox}'), [
				'sender' => $sender,
				'mailbox' => [
					'type' => 'highlight',
					'id' => (string)$mailbox->getId(),
					'name' => $this->getMailboxLabel($mailbox),
				],
			]);
		}
		$subject = $message->getSubject();
		$notification->setParsedMessage($subject !== '' ? $subject : $l->t('No subject'));
		$notification->setLink($this->url->linkToRouteAbsolute('mail.page.thread', [
			'mailboxId' => $message->getMailboxId(),
			'id' => $message->getId(),
		]));
	}

	/**
	 * @throws AlreadyProcessedException
	 */
	private function prepareNewMessages(INotification $notification, IL10N $l): void {
		$parameters = $notification->getSubjectParameters();
		try {
			$mailbox = $this->mailboxMapper->findById((int)$notification->getObjectId());
		} catch (DoesNotExistException) {
			throw new AlreadyProcessedException();
		}
		if ($mailbox->getUnseen() === 0) {
			throw new AlreadyProcessedException();
		}

		$notification->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'mail-dark.svg')));
		$notification->setRichSubject($l->n('%n new message in {mailbox}', '%n new messages in {mailbox}', (int)$parameters['count']), [
			'mailbox' => [
				'type' => 'highlight',
				'id' => (string)$mailbox->getId(),
				'name' => $mailbox->isInbox() ? (string)$parameters['account_email'] : $this->getMailboxLabel($mailbox),
			],
		]);
		$notification->setLink($this->url->linkToRouteAbsolute('mail.page.mailbox', [
			'id' => $mailbox->getId(),
		]));
	}

	/**
	 * Shared/alice@example.com/INBOX reads as alice@example.com
	 */
	private function getMailboxLabel(Mailbox $mailbox): string {
		$delimiter = $mailbox->getDelimiter();
		if ($delimiter === null || $delimiter === '') {
			return $mailbox->getName();
		}

		$segments = explode($delimiter, $mailbox->getName());
		if ($mailbox->isShared() === true && count($segments) > 1) {
			array_shift($segments);
		}
		if (count($segments) > 1 && strcasecmp($segments[count($segments) - 1], 'INBOX') === 0) {
			array_pop($segments);
		}
		return implode($delimiter, $segments);
	}
}
