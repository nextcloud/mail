<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\AuditLog;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Closure;
use OCA\Mail\Account;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\OidcProvider;
use OCA\Mail\Db\Provisioning;
use OCA\Mail\Db\SmimeCertificate;
use OCA\Mail\Db\TextBlockShare;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;

final class AuditLoggerTest extends TestCase {
	private AuditLogger $auditLogger;
	/** @var list<CriticalActionPerformedEvent> */
	private array $events = [];

	protected function setUp(): void {
		parent::setUp();

		$eventDispatcher = $this->createMock(IEventDispatcher::class);
		$eventDispatcher->method('dispatchTyped')
			->willReturnCallback(function (CriticalActionPerformedEvent $event): void {
				$this->events[] = $event;
			});
		$this->auditLogger = new AuditLogger($eventDispatcher);
	}

	private static function imapAccount(): MailAccount {
		$account = new MailAccount();
		$account->setId(7);
		$account->setEmail('alice@example.com');
		$account->setUserId('alice');
		$account->setInboundHost('imap.example.com');
		$account->setOutboundHost('smtp.example.com');
		$account->setAuthMethod('password');
		return $account;
	}

	private static function jmapAccount(): MailAccount {
		$account = self::imapAccount();
		$account->setProtocol(MailAccount::PROTOCOL_JMAP);
		$account->setInboundHost('jmap.example.com');
		return $account;
	}

	private static function sieveAccount(bool $enabled): MailAccount {
		$account = self::imapAccount();
		$account->setSieveEnabled($enabled);
		$account->setSieveHost('sieve.example.com');
		return $account;
	}

	private static function mailbox(): Mailbox {
		$mailbox = new Mailbox();
		$mailbox->setId(11);
		return $mailbox;
	}

	private static function certificate(?string $privateKey): SmimeCertificate {
		$certificate = new SmimeCertificate();
		$certificate->setId(3);
		$certificate->setEmailAddress('alice@example.com');
		$certificate->setUserId('alice');
		$certificate->setPrivateKey($privateKey);
		return $certificate;
	}

	private static function share(string $type, string $shareWith): TextBlockShare {
		$share = new TextBlockShare();
		$share->setTextBlockId(5);
		$share->setType($type);
		$share->setShareWith($shareWith);
		return $share;
	}

	private static function provisioning(): Provisioning {
		$provisioning = new Provisioning();
		$provisioning->setId(2);
		$provisioning->setProvisioningDomain('example.com');
		$provisioning->setImapHost('imap.example.com');
		$provisioning->setSmtpHost('smtp.example.com');
		return $provisioning;
	}

	private static function oidcProvider(): OidcProvider {
		$provider = new OidcProvider();
		$provider->setId(9);
		$provider->setName('Keycloak');
		$provider->setEmailDomain('example.com');
		$provider->setClientId('mail');
		return $provider;
	}

	public static function ownerEntries(): \Iterator {
		yield 'account created (IMAP)' => [
			static fn (AuditLogger $logger) => $logger->accountCreated(self::imapAccount()),
			'mail.account.created',
			'Mail account 7 for "alice@example.com" of user "alice" was created with IMAP server "imap.example.com", SMTP server "smtp.example.com" and authentication "password"',
			['accountId' => 7, 'emailAddress' => 'alice@example.com', 'owner' => 'alice', 'imapHost' => 'imap.example.com', 'smtpHost' => 'smtp.example.com', 'authMethod' => 'password'],
		];
		yield 'account created without SMTP server and authentication method' => [
			static function (AuditLogger $logger): void {
				$account = self::imapAccount();
				$account->setOutboundHost(null);
				$account->setAuthMethod(null);
				$logger->accountCreated($account);
			},
			'mail.account.created',
			'Mail account 7 for "alice@example.com" of user "alice" was created with IMAP server "imap.example.com", SMTP server "" and authentication "password"',
			['accountId' => 7, 'emailAddress' => 'alice@example.com', 'owner' => 'alice', 'imapHost' => 'imap.example.com', 'smtpHost' => '', 'authMethod' => 'password'],
		];
		yield 'account created (JMAP)' => [
			static fn (AuditLogger $logger) => $logger->accountCreated(self::jmapAccount()),
			'mail.account.created',
			'Mail account 7 for "alice@example.com" of user "alice" was created with JMAP server "jmap.example.com"',
			['accountId' => 7, 'emailAddress' => 'alice@example.com', 'owner' => 'alice', 'jmapHost' => 'jmap.example.com'],
		];
		yield 'account updated (IMAP)' => [
			static fn (AuditLogger $logger) => $logger->accountUpdated(self::imapAccount()),
			'mail.account.updated',
			'Mail account 7 for "alice@example.com" of user "alice" was updated with IMAP server "imap.example.com", SMTP server "smtp.example.com" and authentication "password"',
			['accountId' => 7, 'emailAddress' => 'alice@example.com', 'owner' => 'alice', 'imapHost' => 'imap.example.com', 'smtpHost' => 'smtp.example.com', 'authMethod' => 'password'],
		];
		yield 'account updated (JMAP)' => [
			static fn (AuditLogger $logger) => $logger->accountUpdated(self::jmapAccount()),
			'mail.account.updated',
			'Mail account 7 for "alice@example.com" of user "alice" was updated with JMAP server "jmap.example.com"',
			['accountId' => 7, 'emailAddress' => 'alice@example.com', 'owner' => 'alice', 'jmapHost' => 'jmap.example.com'],
		];
		yield 'account deleted' => [
			static fn (AuditLogger $logger) => $logger->accountDeleted(self::imapAccount()),
			'mail.account.deleted',
			'Mail account 7 for "alice@example.com" of user "alice" was deleted',
			['accountId' => 7, 'emailAddress' => 'alice@example.com', 'owner' => 'alice'],
		];
		yield 'delegation granted' => [
			static fn (AuditLogger $logger) => $logger->delegationGranted(new Account(self::imapAccount()), 'bob'),
			'mail.delegation.granted',
			'User "bob" was allowed to act on behalf of user "alice" for mail account 7',
			['delegate' => 'bob', 'owner' => 'alice', 'accountId' => 7],
		];
		yield 'delegation revoked' => [
			static fn (AuditLogger $logger) => $logger->delegationRevoked(new Account(self::imapAccount()), 'bob'),
			'mail.delegation.revoked',
			'User "bob" is no longer allowed to act on behalf of user "alice" for mail account 7',
			['delegate' => 'bob', 'owner' => 'alice', 'accountId' => 7],
		];
		yield 'sieve turned on' => [
			static fn (AuditLogger $logger) => $logger->sieveAccountUpdated(self::sieveAccount(true)),
			'mail.sieve_account.updated',
			'Sieve of mail account 7 of user "alice" was set to server "sieve.example.com"',
			['accountId' => 7, 'owner' => 'alice', 'sieveHost' => 'sieve.example.com'],
		];
		yield 'sieve turned off' => [
			static fn (AuditLogger $logger) => $logger->sieveAccountUpdated(self::sieveAccount(false)),
			'mail.sieve_account.updated',
			'Sieve of mail account 7 of user "alice" was turned off',
			['accountId' => 7, 'owner' => 'alice'],
		];
		yield 'sieve script updated' => [
			static fn (AuditLogger $logger) => $logger->sieveScriptUpdated(7, 'alice'),
			'mail.sieve_script.updated',
			'Active Sieve script of mail account 7 of user "alice" was replaced',
			['accountId' => 7, 'owner' => 'alice'],
		];
		yield 'filters updated without redirect' => [
			static fn (AuditLogger $logger) => $logger->filtersUpdated(self::imapAccount(), []),
			'mail.filters.updated',
			'Filters of mail account 7 of user "alice" were updated, none of them redirects mail',
			['accountId' => 7, 'owner' => 'alice'],
		];
		yield 'filters updated with redirects' => [
			static fn (AuditLogger $logger) => $logger->filtersUpdated(self::imapAccount(), ['bob@example.org', 'carol@example.org']),
			'mail.filters.updated',
			'Filters of mail account 7 of user "alice" were updated and redirect mail to bob@example.org, carol@example.org',
			['accountId' => 7, 'owner' => 'alice', 'redirectRecipients' => 'bob@example.org, carol@example.org'],
		];
		yield 'certificate with private key uploaded' => [
			static fn (AuditLogger $logger) => $logger->smimeCertificateCreated(self::certificate('encrypted-key')),
			'mail.smime_certificate.created',
			'S/MIME certificate 3 for "alice@example.com" of user "alice" was uploaded (private key: yes)',
			['certificateId' => 3, 'emailAddress' => 'alice@example.com', 'owner' => 'alice', 'hasPrivateKey' => 'yes'],
		];
		yield 'certificate without private key uploaded' => [
			static fn (AuditLogger $logger) => $logger->smimeCertificateCreated(self::certificate(null)),
			'mail.smime_certificate.created',
			'S/MIME certificate 3 for "alice@example.com" of user "alice" was uploaded (private key: no)',
			['certificateId' => 3, 'emailAddress' => 'alice@example.com', 'owner' => 'alice', 'hasPrivateKey' => 'no'],
		];
		yield 'certificate deleted' => [
			static fn (AuditLogger $logger) => $logger->smimeCertificateDeleted(self::certificate(null)),
			'mail.smime_certificate.deleted',
			'S/MIME certificate 3 for "alice@example.com" of user "alice" was deleted',
			['certificateId' => 3, 'emailAddress' => 'alice@example.com', 'owner' => 'alice'],
		];
		yield 'text block shared with a user' => [
			static fn (AuditLogger $logger) => $logger->textBlockShareCreated(self::share(TextBlockShare::TYPE_USER, 'bob')),
			'mail.text_block_share.created',
			'Text block 5 was shared with user "bob"',
			['textBlockId' => 5, 'shareType' => 'user', 'sharedWith' => 'bob'],
		];
		yield 'text block shared with a group' => [
			static fn (AuditLogger $logger) => $logger->textBlockShareCreated(self::share(TextBlockShare::TYPE_GROUP, 'staff')),
			'mail.text_block_share.created',
			'Text block 5 was shared with group "staff"',
			['textBlockId' => 5, 'shareType' => 'group', 'sharedWith' => 'staff'],
		];
		yield 'text block share deleted' => [
			static fn (AuditLogger $logger) => $logger->textBlockShareDeleted(self::share(TextBlockShare::TYPE_USER, 'bob')),
			'mail.text_block_share.deleted',
			'Text block 5 is no longer shared with user "bob"',
			['textBlockId' => 5, 'shareType' => 'user', 'sharedWith' => 'bob'],
		];
		yield 'provisioning configuration created' => [
			static fn (AuditLogger $logger) => $logger->provisioningConfigCreated(self::provisioning()),
			'mail.provisioning_config.created',
			'Mail provisioning configuration 2 for domain "example.com" was created with IMAP server "imap.example.com" and SMTP server "smtp.example.com"',
			['provisioningId' => 2, 'provisioningDomain' => 'example.com', 'imapHost' => 'imap.example.com', 'smtpHost' => 'smtp.example.com'],
		];
		yield 'provisioning configuration updated' => [
			static fn (AuditLogger $logger) => $logger->provisioningConfigUpdated(self::provisioning()),
			'mail.provisioning_config.updated',
			'Mail provisioning configuration 2 for domain "example.com" was updated with IMAP server "imap.example.com" and SMTP server "smtp.example.com"',
			['provisioningId' => 2, 'provisioningDomain' => 'example.com', 'imapHost' => 'imap.example.com', 'smtpHost' => 'smtp.example.com'],
		];
		yield 'provisioning configuration deleted' => [
			static fn (AuditLogger $logger) => $logger->provisioningConfigDeleted(self::provisioning()),
			'mail.provisioning_config.deleted',
			'Mail provisioning configuration 2 for domain "example.com" was deleted together with the mail accounts provisioned from it',
			['provisioningId' => 2, 'provisioningDomain' => 'example.com'],
		];
		yield 'provisioning applied' => [
			static fn (AuditLogger $logger) => $logger->provisioningApplied(4),
			'mail.provisioning.applied',
			'The provisioning configurations were applied to 4 mail accounts',
			['accountCount' => 4],
		];
		yield 'Google OAuth updated' => [
			static fn (AuditLogger $logger) => $logger->googleOauthUpdated('client-id'),
			'mail.google_oauth.updated',
			'Google OAuth client "client-id" for mail accounts was updated',
			['clientId' => 'client-id'],
		];
		yield 'Google OAuth deleted' => [
			static fn (AuditLogger $logger) => $logger->googleOauthDeleted(),
			'mail.google_oauth.deleted',
			'Google OAuth client for mail accounts was deleted',
			[],
		];
		yield 'Microsoft OAuth updated' => [
			static fn (AuditLogger $logger) => $logger->microsoftOauthUpdated('client-id', 'tenant'),
			'mail.microsoft_oauth.updated',
			'Microsoft OAuth client "client-id" of tenant "tenant" for mail accounts was updated',
			['clientId' => 'client-id', 'tenantId' => 'tenant'],
		];
		yield 'Microsoft OAuth deleted' => [
			static fn (AuditLogger $logger) => $logger->microsoftOauthDeleted(),
			'mail.microsoft_oauth.deleted',
			'Microsoft OAuth client for mail accounts was deleted',
			[],
		];
		yield 'OIDC provider created' => [
			static fn (AuditLogger $logger) => $logger->oidcProviderCreated(self::oidcProvider()),
			'mail.oidc_provider.created',
			'OIDC provider 9 "Keycloak" for email domain "example.com" with client "mail" was created',
			['providerId' => 9, 'name' => 'Keycloak', 'emailDomain' => 'example.com', 'clientId' => 'mail'],
		];
		yield 'OIDC provider updated' => [
			static fn (AuditLogger $logger) => $logger->oidcProviderUpdated(self::oidcProvider()),
			'mail.oidc_provider.updated',
			'OIDC provider 9 "Keycloak" for email domain "example.com" with client "mail" was updated',
			['providerId' => 9, 'name' => 'Keycloak', 'emailDomain' => 'example.com', 'clientId' => 'mail'],
		];
		yield 'OIDC provider deleted' => [
			static fn (AuditLogger $logger) => $logger->oidcProviderDeleted(self::oidcProvider()),
			'mail.oidc_provider.deleted',
			'OIDC provider 9 "Keycloak" for email domain "example.com" with client "mail" was deleted',
			['providerId' => 9, 'name' => 'Keycloak', 'emailDomain' => 'example.com', 'clientId' => 'mail'],
		];
		yield 'anti-spam addresses set' => [
			static fn (AuditLogger $logger) => $logger->antispamConfigUpdated('spam@example.com', 'ham@example.com'),
			'mail.antispam_config.updated',
			'Anti-spam report addresses were set to "spam@example.com" for spam and "ham@example.com" for not spam',
			['spamAddress' => 'spam@example.com', 'hamAddress' => 'ham@example.com'],
		];
		yield 'anti-spam addresses deleted' => [
			static fn (AuditLogger $logger) => $logger->antispamConfigDeleted(),
			'mail.antispam_config.deleted',
			'Anti-spam report addresses were deleted',
			[],
		];
		yield 'LLM processing enabled' => [
			static fn (AuditLogger $logger) => $logger->llmProcessingUpdated(true),
			'mail.llm_processing.updated',
			'Processing mail content with large language models was enabled',
			['state' => 'enabled'],
		];
		yield 'LLM processing disabled' => [
			static fn (AuditLogger $logger) => $logger->llmProcessingUpdated(false),
			'mail.llm_processing.updated',
			'Processing mail content with large language models was disabled',
			['state' => 'disabled'],
		];
		yield 'new accounts allowed' => [
			static fn (AuditLogger $logger) => $logger->allowNewAccountsUpdated(true),
			'mail.allow_new_accounts.updated',
			'Users were allowed to add their own mail accounts',
			['state' => 'allowed'],
		];
		yield 'new accounts not allowed' => [
			static fn (AuditLogger $logger) => $logger->allowNewAccountsUpdated(false),
			'mail.allow_new_accounts.updated',
			'Users were not allowed to add their own mail accounts',
			['state' => 'not allowed'],
		];
		yield 'mailbox deleted' => [
			static fn (AuditLogger $logger) => $logger->mailboxDeleted(new Account(self::imapAccount()), self::mailbox()),
			'mail.mailbox.deleted',
			'Mailbox 11 of mail account 7 of user "alice" was deleted',
			['mailboxId' => 11, 'accountId' => 7, 'owner' => 'alice'],
		];
		yield 'mailbox cleared' => [
			static fn (AuditLogger $logger) => $logger->mailboxCleared(new Account(self::imapAccount()), self::mailbox()),
			'mail.mailbox.cleared',
			'All messages of mailbox 11 of mail account 7 of user "alice" were deleted',
			['mailboxId' => 11, 'accountId' => 7, 'owner' => 'alice'],
		];
	}

	public static function delegatedEntries(): \Iterator {
		yield 'account settings' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedAccountSettingsUpdated($delegate, $owner, 7),
			'mail.delegated_account_settings.updated',
			'bob updated settings for account <7> on behalf of alice',
			['delegate' => 'bob', 'accountId' => 7, 'owner' => 'alice'],
		];
		yield 'account signature' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedAccountSignatureUpdated($delegate, $owner, 7),
			'mail.delegated_account_signature.updated',
			'bob updated signature for account <7> on behalf of alice',
			['delegate' => 'bob', 'accountId' => 7, 'owner' => 'alice'],
		];
		yield 'account S/MIME certificate' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedAccountSmimeCertificateUpdated($delegate, $owner, 7),
			'mail.delegated_account_smime_certificate.updated',
			'bob updated S/MIME certificate for account <7> on behalf of alice',
			['delegate' => 'bob', 'accountId' => 7, 'owner' => 'alice'],
		];
		yield 'alias created' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedAliasCreated($delegate, $owner, 4),
			'mail.delegated_alias.created',
			'bob created alias: 4 on behalf of alice',
			['delegate' => 'bob', 'aliasId' => 4, 'owner' => 'alice'],
		];
		yield 'alias updated' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedAliasUpdated($delegate, $owner, 4),
			'mail.delegated_alias.updated',
			'bob updated alias: 4 on behalf of alice',
			['delegate' => 'bob', 'aliasId' => 4, 'owner' => 'alice'],
		];
		yield 'alias deleted' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedAliasDeleted($delegate, $owner, 4),
			'mail.delegated_alias.deleted',
			'bob deleted alias: 4 on behalf of alice',
			['delegate' => 'bob', 'aliasId' => 4, 'owner' => 'alice'],
		];
		yield 'alias signature' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedAliasSignatureUpdated($delegate, $owner, 4),
			'mail.delegated_alias_signature.updated',
			'bob updated signature for alias: 4 on behalf of alice',
			['delegate' => 'bob', 'aliasId' => 4, 'owner' => 'alice'],
		];
		yield 'mailbox created' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMailboxCreated($delegate, $owner, 11),
			'mail.delegated_mailbox.created',
			'bob created mailbox: 11 on behalf of alice',
			['delegate' => 'bob', 'mailboxId' => 11, 'owner' => 'alice'],
		];
		yield 'mailbox renamed' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMailboxRenamed($delegate, $owner, 11, 'Archive'),
			'mail.delegated_mailbox.renamed',
			'bob renamed mailbox: 11 to Archive on behalf of alice',
			['delegate' => 'bob', 'mailboxId' => 11, 'name' => 'Archive', 'owner' => 'alice'],
		];
		yield 'mailbox subscribed' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMailboxSubscriptionUpdated($delegate, $owner, 11, true),
			'mail.delegated_mailbox.subscribed',
			'bob subscribed to mailbox: 11 on behalf of alice',
			['delegate' => 'bob', 'mailboxId' => 11, 'owner' => 'alice'],
		];
		yield 'mailbox unsubscribed' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMailboxSubscriptionUpdated($delegate, $owner, 11, false),
			'mail.delegated_mailbox.unsubscribed',
			'bob unsubscribed from mailbox: 11 on behalf of alice',
			['delegate' => 'bob', 'mailboxId' => 11, 'owner' => 'alice'],
		];
		yield 'mailbox sync enabled' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMailboxSyncUpdated($delegate, $owner, 11, true),
			'mail.delegated_mailbox_sync.enabled',
			'bob enabled background sync for mailbox: 11 on behalf of alice',
			['delegate' => 'bob', 'mailboxId' => 11, 'owner' => 'alice'],
		];
		yield 'mailbox sync disabled' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMailboxSyncUpdated($delegate, $owner, 11, false),
			'mail.delegated_mailbox_sync.disabled',
			'bob disabled background sync for mailbox: 11 on behalf of alice',
			['delegate' => 'bob', 'mailboxId' => 11, 'owner' => 'alice'],
		];
		yield 'mailbox marked read' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMailboxMarkedRead($delegate, $owner, 11),
			'mail.delegated_mailbox.marked_read',
			'bob marked all messages as read in mailbox: 11 on behalf of alice',
			['delegate' => 'bob', 'mailboxId' => 11, 'owner' => 'alice'],
		];
		yield 'mailbox repaired' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMailboxRepaired($delegate, $owner, 11),
			'mail.delegated_mailbox.repaired',
			'bob repaired mailbox: 11 on behalf of alice',
			['delegate' => 'bob', 'mailboxId' => 11, 'owner' => 'alice'],
		];
		yield 'message sent' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageSendAttempted($delegate, $owner, LocalMessage::STATUS_PROCESSED),
			'mail.delegated_message.sent',
			'bob sent a message on behalf of alice',
			['delegate' => 'bob', 'owner' => 'alice'],
		];
		yield 'message sent without sent mailbox' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageSendAttempted($delegate, $owner, LocalMessage::STATUS_NO_SENT_MAILBOX),
			'mail.delegated_message.send_failed',
			'bob attempted sending a message on behalf of alice but no sent mailbox is configured',
			['delegate' => 'bob', 'owner' => 'alice'],
		];
		yield 'message not sent by SMTP' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageSendAttempted($delegate, $owner, LocalMessage::STATUS_SMPT_SEND_FAIL),
			'mail.delegated_message.send_failed',
			'bob attempted sending a message on behalf of alice but SMTP sending failed',
			['delegate' => 'bob', 'owner' => 'alice'],
		];
		yield 'message sent but not copied' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageSendAttempted($delegate, $owner, LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL),
			'mail.delegated_message.sent',
			'bob sent a message on behalf of alice but copying to sent mailbox failed',
			['delegate' => 'bob', 'owner' => 'alice'],
		];
		yield 'message not sent for another reason' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageSendAttempted($delegate, $owner, LocalMessage::STATUS_TOO_MANY_RECIPIENTS),
			'mail.delegated_message.send_failed',
			'bob attempted sending a message on behalf of alice but an unknown error occurred',
			['delegate' => 'bob', 'owner' => 'alice'],
		];
		yield 'message without send status' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageSendAttempted($delegate, $owner, null),
			'mail.delegated_message.send_failed',
			'bob attempted sending a message on behalf of alice but an unknown error occurred',
			['delegate' => 'bob', 'owner' => 'alice'],
		];
		yield 'message moved' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageMoved($delegate, $owner, 21, 12),
			'mail.delegated_message.moved',
			'bob moved message <21> to mailbox <12> on behalf of alice',
			['delegate' => 'bob', 'messageId' => 21, 'destinationMailboxId' => 12, 'owner' => 'alice'],
		];
		yield 'message snoozed' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageSnoozed($delegate, $owner, 21, 1767225600),
			'mail.delegated_message.snoozed',
			'bob snoozed message <21> until <1767225600> on behalf of alice',
			['delegate' => 'bob', 'messageId' => 21, 'snoozedUntil' => 1767225600, 'owner' => 'alice'],
		];
		yield 'message unsnoozed' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageUnsnoozed($delegate, $owner, 21),
			'mail.delegated_message.unsnoozed',
			'bob unsnoozed message <21> on behalf of alice',
			['delegate' => 'bob', 'messageId' => 21, 'owner' => 'alice'],
		];
		yield 'message flags' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageFlagsUpdated($delegate, $owner, 21, ['seen' => true, 'flagged' => false]),
			'mail.delegated_message_flags.updated',
			'bob updated flags on message <21> with [seen=true, flagged=false] on behalf of alice',
			['delegate' => 'bob', 'messageId' => 21, 'flags' => 'seen=true, flagged=false', 'owner' => 'alice'],
		];
		yield 'message tag assigned' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageTagAssigned($delegate, $owner, 21, '$label1'),
			'mail.delegated_message_tag.assigned',
			'bob assigned tag <$label1> to message <21> on behalf of alice',
			['delegate' => 'bob', 'tag' => '$label1', 'messageId' => 21, 'owner' => 'alice'],
		];
		yield 'message tag unassigned' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageTagUnassigned($delegate, $owner, 21, '$label1'),
			'mail.delegated_message_tag.unassigned',
			'bob unassigned tag <$label1> from message <21> on behalf of alice',
			['delegate' => 'bob', 'tag' => '$label1', 'messageId' => 21, 'owner' => 'alice'],
		];
		yield 'message deleted' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMessageDeleted($delegate, $owner, 21),
			'mail.delegated_message.deleted',
			'bob deleted message <21> on behalf of alice',
			['delegate' => 'bob', 'messageId' => 21, 'owner' => 'alice'],
		];
		yield 'thread moved' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedThreadMoved($delegate, $owner, 21, 12),
			'mail.delegated_thread.moved',
			'bob moved thread <21> to mailbox <12> on behalf of alice',
			['delegate' => 'bob', 'messageId' => 21, 'destinationMailboxId' => 12, 'owner' => 'alice'],
		];
		yield 'thread snoozed' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedThreadSnoozed($delegate, $owner, 21, 1767225600, 12),
			'mail.delegated_thread.snoozed',
			'bob snoozed thread <21> until <1767225600> in mailbox <12> on behalf of alice',
			['delegate' => 'bob', 'messageId' => 21, 'snoozedUntil' => 1767225600, 'destinationMailboxId' => 12, 'owner' => 'alice'],
		];
		yield 'thread unsnoozed' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedThreadUnsnoozed($delegate, $owner, 21),
			'mail.delegated_thread.unsnoozed',
			'bob unsnoozed thread <21> on behalf of alice',
			['delegate' => 'bob', 'messageId' => 21, 'owner' => 'alice'],
		];
		yield 'thread deleted' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedThreadDeleted($delegate, $owner, 21),
			'mail.delegated_thread.deleted',
			'bob deleted thread <21> on behalf of alice',
			['delegate' => 'bob', 'messageId' => 21, 'owner' => 'alice'],
		];
		yield 'draft created' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedDraftCreated($delegate, $owner, 31),
			'mail.delegated_draft.created',
			'bob created draft: 31 on behalf of alice',
			['delegate' => 'bob', 'draftId' => 31, 'owner' => 'alice'],
		];
		yield 'draft moved' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedDraftMoved($delegate, $owner, 31),
			'mail.delegated_draft.moved',
			'bob moved draft: 31 to the IMAP server on behalf of alice',
			['delegate' => 'bob', 'draftId' => 31, 'owner' => 'alice'],
		];
		yield 'draft deleted' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedDraftDeleted($delegate, $owner, 31),
			'mail.delegated_draft.deleted',
			'bob deleted draft: 31 on behalf of alice',
			['delegate' => 'bob', 'draftId' => 31, 'owner' => 'alice'],
		];
		yield 'outbox message created' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedOutboxMessageCreated($delegate, $owner, 7),
			'mail.delegated_outbox_message.created',
			'bob created an outbox message for account <7> on behalf of alice',
			['delegate' => 'bob', 'accountId' => 7, 'owner' => 'alice'],
		];
		yield 'outbox message created from a draft' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedOutboxMessageCreatedFromDraft($delegate, $owner, 31),
			'mail.delegated_outbox_message.created_from_draft',
			'bob created an outbox message from draft <31> on behalf of alice',
			['delegate' => 'bob', 'draftId' => 31, 'owner' => 'alice'],
		];
		yield 'outbox message updated' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedOutboxMessageUpdated($delegate, $owner, 41, 7),
			'mail.delegated_outbox_message.updated',
			'bob updated outbox message <41> for account <7> on behalf of alice',
			['delegate' => 'bob', 'outboxMessageId' => 41, 'accountId' => 7, 'owner' => 'alice'],
		];
		yield 'outbox message sent' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedOutboxMessageSendAttempted($delegate, $owner, 41, LocalMessage::STATUS_PROCESSED),
			'mail.delegated_outbox_message.sent',
			'bob sent outbox message <41> on behalf of alice',
			['delegate' => 'bob', 'outboxMessageId' => 41, 'owner' => 'alice'],
		];
		yield 'outbox message not sent' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedOutboxMessageSendAttempted($delegate, $owner, 41, LocalMessage::STATUS_SMPT_SEND_FAIL),
			'mail.delegated_outbox_message.send_failed',
			'bob attempted sending outbox message <41> on behalf of alice but sending failed',
			['delegate' => 'bob', 'outboxMessageId' => 41, 'owner' => 'alice'],
		];
		yield 'outbox message without send status' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedOutboxMessageSendAttempted($delegate, $owner, 41, null),
			'mail.delegated_outbox_message.send_failed',
			'bob attempted sending outbox message <41> on behalf of alice but sending failed',
			['delegate' => 'bob', 'outboxMessageId' => 41, 'owner' => 'alice'],
		];
		yield 'outbox message deleted' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedOutboxMessageDeleted($delegate, $owner, 41),
			'mail.delegated_outbox_message.deleted',
			'bob deleted outbox message <41> on behalf of alice',
			['delegate' => 'bob', 'outboxMessageId' => 41, 'owner' => 'alice'],
		];
		yield 'mailing list unsubscribed' => [
			static fn (AuditLogger $logger, string $delegate, string $owner) => $logger->delegatedMailingListUnsubscribed($delegate, $owner, 21),
			'mail.delegated_mailing_list.unsubscribed',
			'bob unsubscribed from mailing list: 21 on behalf of alice',
			['delegate' => 'bob', 'messageId' => 21, 'owner' => 'alice'],
		];
	}

	/**
	 * @dataProvider ownerEntries
	 */
	public function testOwnerEntry(Closure $log, string $operation, string $line, array $parameters): void {
		$log($this->auditLogger);

		$this->assertEntry($operation, $line, $parameters);
	}

	/**
	 * @dataProvider delegatedEntries
	 */
	public function testDelegatedEntry(Closure $log, string $operation, string $line, array $parameters): void {
		$log($this->auditLogger, 'bob', 'alice');

		$this->assertEntry($operation, $line, $parameters);
	}

	/**
	 * @dataProvider delegatedEntries
	 */
	public function testOwnActionIsNotLoggedAsDelegated(Closure $log): void {
		$log($this->auditLogger, 'alice', 'alice');

		self::assertSame([], $this->events);
	}

	private function assertEntry(string $operation, string $line, array $parameters): void {
		self::assertCount(1, $this->events);
		$event = $this->events[0];
		self::assertSame($parameters, $event->getParameters());
		self::assertCount(substr_count($event->getLogMessage(), '%s'), $parameters);
		self::assertSame($line, vsprintf($event->getLogMessage(), array_values($parameters)));
		if (method_exists($event, 'getOperation')) {
			self::assertSame($operation, $event->getOperation());
		}
	}
}
