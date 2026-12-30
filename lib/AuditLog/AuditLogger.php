<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\AuditLog;

use OCA\Mail\Account;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\OidcProvider;
use OCA\Mail\Db\Provisioning;
use OCA\Mail\Db\SmimeCertificate;
use OCA\Mail\Db\TextBlockShare;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;

/**
 * Writes the entries of the admin audit log
 *
 * Servers before Nextcloud 36 log only the message, so every parameter has a
 * placeholder in it, in the same order.
 */
class AuditLogger {
	public function __construct(
		private readonly IEventDispatcher $eventDispatcher,
	) {
	}

	public function accountCreated(MailAccount $account): void {
		$this->logAccountChange('mail.account.created', 'created', $account);
	}

	public function accountUpdated(MailAccount $account): void {
		$this->logAccountChange('mail.account.updated', 'updated', $account);
	}

	public function accountDeleted(MailAccount $account): void {
		$this->log('mail.account.deleted', 'Mail account %s for "%s" of user "%s" was deleted', [
			'accountId' => $account->getId(),
			'emailAddress' => $account->getEmail(),
			'owner' => $account->getUserId(),
		]);
	}

	public function delegationGranted(Account $account, string $delegateUserId): void {
		$this->log('mail.delegation.granted', 'User "%s" was allowed to act on behalf of user "%s" for mail account %s', [
			'delegate' => $delegateUserId,
			'owner' => $account->getUserId(),
			'accountId' => $account->getId(),
		]);
	}

	public function delegationRevoked(Account $account, string $delegateUserId): void {
		$this->log('mail.delegation.revoked', 'User "%s" is no longer allowed to act on behalf of user "%s" for mail account %s', [
			'delegate' => $delegateUserId,
			'owner' => $account->getUserId(),
			'accountId' => $account->getId(),
		]);
	}

	public function sieveAccountUpdated(MailAccount $account): void {
		$sieveHost = $account->getSieveHost();
		if ($account->isSieveEnabled() !== true || $sieveHost === null) {
			$this->log('mail.sieve_account.updated', 'Sieve of mail account %s of user "%s" was turned off', [
				'accountId' => $account->getId(),
				'owner' => $account->getUserId(),
			]);
			return;
		}
		$this->log('mail.sieve_account.updated', 'Sieve of mail account %s of user "%s" was set to server "%s"', [
			'accountId' => $account->getId(),
			'owner' => $account->getUserId(),
			'sieveHost' => $sieveHost,
		]);
	}

	public function sieveScriptUpdated(int $accountId, string $userId): void {
		$this->log('mail.sieve_script.updated', 'Active Sieve script of mail account %s of user "%s" was replaced', [
			'accountId' => $accountId,
			'owner' => $userId,
		]);
	}

	/**
	 * @param list<string> $redirectRecipients
	 */
	public function filtersUpdated(MailAccount $account, array $redirectRecipients): void {
		if ($redirectRecipients === []) {
			$this->log('mail.filters.updated', 'Filters of mail account %s of user "%s" were updated, none of them redirects mail', [
				'accountId' => $account->getId(),
				'owner' => $account->getUserId(),
			]);
			return;
		}
		$this->log('mail.filters.updated', 'Filters of mail account %s of user "%s" were updated and redirect mail to %s', [
			'accountId' => $account->getId(),
			'owner' => $account->getUserId(),
			'redirectRecipients' => implode(', ', $redirectRecipients),
		]);
	}

	public function smimeCertificateCreated(SmimeCertificate $certificate): void {
		$this->log('mail.smime_certificate.created', 'S/MIME certificate %s for "%s" of user "%s" was uploaded (private key: %s)', [
			'certificateId' => $certificate->getId(),
			'emailAddress' => $certificate->getEmailAddress(),
			'owner' => $certificate->getUserId(),
			'hasPrivateKey' => $certificate->getPrivateKey() === null ? 'no' : 'yes',
		]);
	}

	public function smimeCertificateDeleted(SmimeCertificate $certificate): void {
		$this->log('mail.smime_certificate.deleted', 'S/MIME certificate %s for "%s" of user "%s" was deleted', [
			'certificateId' => $certificate->getId(),
			'emailAddress' => $certificate->getEmailAddress(),
			'owner' => $certificate->getUserId(),
		]);
	}

	public function textBlockShareCreated(TextBlockShare $share): void {
		$this->log('mail.text_block_share.created', 'Text block %s was shared with %s "%s"', [
			'textBlockId' => $share->getTextBlockId(),
			'shareType' => $share->getType(),
			'sharedWith' => $share->getShareWith(),
		]);
	}

	public function textBlockShareDeleted(TextBlockShare $share): void {
		$this->log('mail.text_block_share.deleted', 'Text block %s is no longer shared with %s "%s"', [
			'textBlockId' => $share->getTextBlockId(),
			'shareType' => $share->getType(),
			'sharedWith' => $share->getShareWith(),
		]);
	}

	public function provisioningConfigCreated(Provisioning $provisioning): void {
		$this->logProvisioningChange('mail.provisioning_config.created', 'created', $provisioning);
	}

	public function provisioningConfigUpdated(Provisioning $provisioning): void {
		$this->logProvisioningChange('mail.provisioning_config.updated', 'updated', $provisioning);
	}

	public function provisioningConfigDeleted(Provisioning $provisioning): void {
		$this->log('mail.provisioning_config.deleted', 'Mail provisioning configuration %s for domain "%s" was deleted together with the mail accounts provisioned from it', [
			'provisioningId' => $provisioning->getId(),
			'provisioningDomain' => $provisioning->getProvisioningDomain(),
		]);
	}

	public function provisioningApplied(int $accountCount): void {
		$this->log('mail.provisioning.applied', 'The provisioning configurations were applied to %s mail accounts', [
			'accountCount' => $accountCount,
		]);
	}

	public function googleOauthUpdated(string $clientId): void {
		$this->log('mail.google_oauth.updated', 'Google OAuth client "%s" for mail accounts was updated', [
			'clientId' => $clientId,
		]);
	}

	public function googleOauthDeleted(): void {
		$this->log('mail.google_oauth.deleted', 'Google OAuth client for mail accounts was deleted', []);
	}

	public function microsoftOauthUpdated(string $clientId, string $tenantId): void {
		$this->log('mail.microsoft_oauth.updated', 'Microsoft OAuth client "%s" of tenant "%s" for mail accounts was updated', [
			'clientId' => $clientId,
			'tenantId' => $tenantId,
		]);
	}

	public function microsoftOauthDeleted(): void {
		$this->log('mail.microsoft_oauth.deleted', 'Microsoft OAuth client for mail accounts was deleted', []);
	}

	public function oidcProviderCreated(OidcProvider $provider): void {
		$this->logOidcProviderChange('mail.oidc_provider.created', 'created', $provider);
	}

	public function oidcProviderUpdated(OidcProvider $provider): void {
		$this->logOidcProviderChange('mail.oidc_provider.updated', 'updated', $provider);
	}

	public function oidcProviderDeleted(OidcProvider $provider): void {
		$this->logOidcProviderChange('mail.oidc_provider.deleted', 'deleted', $provider);
	}

	public function antispamConfigUpdated(string $spamAddress, string $hamAddress): void {
		$this->log('mail.antispam_config.updated', 'Anti-spam report addresses were set to "%s" for spam and "%s" for not spam', [
			'spamAddress' => $spamAddress,
			'hamAddress' => $hamAddress,
		]);
	}

	public function antispamConfigDeleted(): void {
		$this->log('mail.antispam_config.deleted', 'Anti-spam report addresses were deleted', []);
	}

	public function llmProcessingUpdated(bool $enabled): void {
		$this->log('mail.llm_processing.updated', 'Processing mail content with large language models was %s', [
			'state' => $enabled ? 'enabled' : 'disabled',
		]);
	}

	public function allowNewAccountsUpdated(bool $allowed): void {
		$this->log('mail.allow_new_accounts.updated', 'Users were %s to add their own mail accounts', [
			'state' => $allowed ? 'allowed' : 'not allowed',
		]);
	}

	public function mailboxDeleted(Account $account, Mailbox $mailbox): void {
		$this->log('mail.mailbox.deleted', 'Mailbox %s of mail account %s of user "%s" was deleted', [
			'mailboxId' => $mailbox->getId(),
			'accountId' => $account->getId(),
			'owner' => $account->getUserId(),
		]);
	}

	public function mailboxCleared(Account $account, Mailbox $mailbox): void {
		$this->log('mail.mailbox.cleared', 'All messages of mailbox %s of mail account %s of user "%s" were deleted', [
			'mailboxId' => $mailbox->getId(),
			'accountId' => $account->getId(),
			'owner' => $account->getUserId(),
		]);
	}

	public function delegatedAccountSettingsUpdated(string $currentUserId, string $effectiveUserId, int $accountId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_account_settings.updated', '%s updated settings for account <%s> on behalf of %s', [
			'accountId' => $accountId,
		]);
	}

	public function delegatedAccountSignatureUpdated(string $currentUserId, string $effectiveUserId, int $accountId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_account_signature.updated', '%s updated signature for account <%s> on behalf of %s', [
			'accountId' => $accountId,
		]);
	}

	public function delegatedAccountSmimeCertificateUpdated(string $currentUserId, string $effectiveUserId, int $accountId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_account_smime_certificate.updated', '%s updated S/MIME certificate for account <%s> on behalf of %s', [
			'accountId' => $accountId,
		]);
	}

	public function delegatedAliasCreated(string $currentUserId, string $effectiveUserId, int $aliasId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_alias.created', '%s created alias: %s on behalf of %s', [
			'aliasId' => $aliasId,
		]);
	}

	public function delegatedAliasUpdated(string $currentUserId, string $effectiveUserId, int $aliasId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_alias.updated', '%s updated alias: %s on behalf of %s', [
			'aliasId' => $aliasId,
		]);
	}

	public function delegatedAliasDeleted(string $currentUserId, string $effectiveUserId, int $aliasId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_alias.deleted', '%s deleted alias: %s on behalf of %s', [
			'aliasId' => $aliasId,
		]);
	}

	public function delegatedAliasSignatureUpdated(string $currentUserId, string $effectiveUserId, int $aliasId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_alias_signature.updated', '%s updated signature for alias: %s on behalf of %s', [
			'aliasId' => $aliasId,
		]);
	}

	public function delegatedMailboxCreated(string $currentUserId, string $effectiveUserId, int $mailboxId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_mailbox.created', '%s created mailbox: %s on behalf of %s', [
			'mailboxId' => $mailboxId,
		]);
	}

	public function delegatedMailboxRenamed(string $currentUserId, string $effectiveUserId, int $mailboxId, string $name): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_mailbox.renamed', '%s renamed mailbox: %s to %s on behalf of %s', [
			'mailboxId' => $mailboxId,
			'name' => $name,
		]);
	}

	public function delegatedMailboxSubscriptionUpdated(string $currentUserId, string $effectiveUserId, int $mailboxId, bool $subscribed): void {
		[$operation, $message] = $subscribed
			? ['mail.delegated_mailbox.subscribed', '%s subscribed to mailbox: %s on behalf of %s']
			: ['mail.delegated_mailbox.unsubscribed', '%s unsubscribed from mailbox: %s on behalf of %s'];
		$this->logDelegated($currentUserId, $effectiveUserId, $operation, $message, [
			'mailboxId' => $mailboxId,
		]);
	}

	public function delegatedMailboxSyncUpdated(string $currentUserId, string $effectiveUserId, int $mailboxId, bool $syncInBackground): void {
		[$operation, $message] = $syncInBackground
			? ['mail.delegated_mailbox_sync.enabled', '%s enabled background sync for mailbox: %s on behalf of %s']
			: ['mail.delegated_mailbox_sync.disabled', '%s disabled background sync for mailbox: %s on behalf of %s'];
		$this->logDelegated($currentUserId, $effectiveUserId, $operation, $message, [
			'mailboxId' => $mailboxId,
		]);
	}

	public function delegatedMailboxMarkedRead(string $currentUserId, string $effectiveUserId, int $mailboxId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_mailbox.marked_read', '%s marked all messages as read in mailbox: %s on behalf of %s', [
			'mailboxId' => $mailboxId,
		]);
	}

	public function delegatedMailboxRepaired(string $currentUserId, string $effectiveUserId, int $mailboxId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_mailbox.repaired', '%s repaired mailbox: %s on behalf of %s', [
			'mailboxId' => $mailboxId,
		]);
	}

	public function delegatedMessageSendAttempted(string $currentUserId, string $effectiveUserId, ?int $status): void {
		[$operation, $message] = match ($status) {
			LocalMessage::STATUS_PROCESSED => ['mail.delegated_message.sent', '%s sent a message on behalf of %s'],
			LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL => ['mail.delegated_message.sent', '%s sent a message on behalf of %s but copying to sent mailbox failed'],
			LocalMessage::STATUS_NO_SENT_MAILBOX => ['mail.delegated_message.send_failed', '%s attempted sending a message on behalf of %s but no sent mailbox is configured'],
			LocalMessage::STATUS_SMPT_SEND_FAIL => ['mail.delegated_message.send_failed', '%s attempted sending a message on behalf of %s but SMTP sending failed'],
			default => ['mail.delegated_message.send_failed', '%s attempted sending a message on behalf of %s but an unknown error occurred'],
		};
		$this->logDelegated($currentUserId, $effectiveUserId, $operation, $message, []);
	}

	public function delegatedMessageMoved(string $currentUserId, string $effectiveUserId, int $messageId, int $destinationMailboxId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_message.moved', '%s moved message <%s> to mailbox <%s> on behalf of %s', [
			'messageId' => $messageId,
			'destinationMailboxId' => $destinationMailboxId,
		]);
	}

	public function delegatedMessageSnoozed(string $currentUserId, string $effectiveUserId, int $messageId, int $unixTimestamp): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_message.snoozed', '%s snoozed message <%s> until <%s> on behalf of %s', [
			'messageId' => $messageId,
			'snoozedUntil' => $unixTimestamp,
		]);
	}

	public function delegatedMessageUnsnoozed(string $currentUserId, string $effectiveUserId, int $messageId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_message.unsnoozed', '%s unsnoozed message <%s> on behalf of %s', [
			'messageId' => $messageId,
		]);
	}

	/**
	 * @param array<string, bool> $flags
	 */
	public function delegatedMessageFlagsUpdated(string $currentUserId, string $effectiveUserId, int $messageId, array $flags): void {
		$flagChanges = array_map(static fn (string $flag, bool $value): string => $flag . '=' . ($value ? 'true' : 'false'), array_keys($flags), $flags);
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_message_flags.updated', '%s updated flags on message <%s> with [%s] on behalf of %s', [
			'messageId' => $messageId,
			'flags' => implode(', ', $flagChanges),
		]);
	}

	public function delegatedMessageTagAssigned(string $currentUserId, string $effectiveUserId, int $messageId, string $imapLabel): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_message_tag.assigned', '%s assigned tag <%s> to message <%s> on behalf of %s', [
			'tag' => $imapLabel,
			'messageId' => $messageId,
		]);
	}

	public function delegatedMessageTagUnassigned(string $currentUserId, string $effectiveUserId, int $messageId, string $imapLabel): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_message_tag.unassigned', '%s unassigned tag <%s> from message <%s> on behalf of %s', [
			'tag' => $imapLabel,
			'messageId' => $messageId,
		]);
	}

	public function delegatedMessageDeleted(string $currentUserId, string $effectiveUserId, int $messageId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_message.deleted', '%s deleted message <%s> on behalf of %s', [
			'messageId' => $messageId,
		]);
	}

	public function delegatedThreadMoved(string $currentUserId, string $effectiveUserId, int $messageId, int $destinationMailboxId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_thread.moved', '%s moved thread <%s> to mailbox <%s> on behalf of %s', [
			'messageId' => $messageId,
			'destinationMailboxId' => $destinationMailboxId,
		]);
	}

	public function delegatedThreadSnoozed(string $currentUserId, string $effectiveUserId, int $messageId, int $unixTimestamp, int $destinationMailboxId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_thread.snoozed', '%s snoozed thread <%s> until <%s> in mailbox <%s> on behalf of %s', [
			'messageId' => $messageId,
			'snoozedUntil' => $unixTimestamp,
			'destinationMailboxId' => $destinationMailboxId,
		]);
	}

	public function delegatedThreadUnsnoozed(string $currentUserId, string $effectiveUserId, int $messageId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_thread.unsnoozed', '%s unsnoozed thread <%s> on behalf of %s', [
			'messageId' => $messageId,
		]);
	}

	public function delegatedThreadDeleted(string $currentUserId, string $effectiveUserId, int $messageId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_thread.deleted', '%s deleted thread <%s> on behalf of %s', [
			'messageId' => $messageId,
		]);
	}

	public function delegatedDraftCreated(string $currentUserId, string $effectiveUserId, int $draftId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_draft.created', '%s created draft: %s on behalf of %s', [
			'draftId' => $draftId,
		]);
	}

	public function delegatedDraftMoved(string $currentUserId, string $effectiveUserId, int $draftId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_draft.moved', '%s moved draft: %s to the IMAP server on behalf of %s', [
			'draftId' => $draftId,
		]);
	}

	public function delegatedDraftDeleted(string $currentUserId, string $effectiveUserId, int $draftId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_draft.deleted', '%s deleted draft: %s on behalf of %s', [
			'draftId' => $draftId,
		]);
	}

	public function delegatedOutboxMessageCreated(string $currentUserId, string $effectiveUserId, int $accountId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_outbox_message.created', '%s created an outbox message for account <%s> on behalf of %s', [
			'accountId' => $accountId,
		]);
	}

	public function delegatedOutboxMessageCreatedFromDraft(string $currentUserId, string $effectiveUserId, int $draftId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_outbox_message.created_from_draft', '%s created an outbox message from draft <%s> on behalf of %s', [
			'draftId' => $draftId,
		]);
	}

	public function delegatedOutboxMessageUpdated(string $currentUserId, string $effectiveUserId, int $outboxMessageId, int $accountId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_outbox_message.updated', '%s updated outbox message <%s> for account <%s> on behalf of %s', [
			'outboxMessageId' => $outboxMessageId,
			'accountId' => $accountId,
		]);
	}

	public function delegatedOutboxMessageSendAttempted(string $currentUserId, string $effectiveUserId, int $outboxMessageId, ?int $status): void {
		[$operation, $message] = $status === LocalMessage::STATUS_PROCESSED
			? ['mail.delegated_outbox_message.sent', '%s sent outbox message <%s> on behalf of %s']
			: ['mail.delegated_outbox_message.send_failed', '%s attempted sending outbox message <%s> on behalf of %s but sending failed'];
		$this->logDelegated($currentUserId, $effectiveUserId, $operation, $message, [
			'outboxMessageId' => $outboxMessageId,
		]);
	}

	public function delegatedOutboxMessageDeleted(string $currentUserId, string $effectiveUserId, int $outboxMessageId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_outbox_message.deleted', '%s deleted outbox message <%s> on behalf of %s', [
			'outboxMessageId' => $outboxMessageId,
		]);
	}

	public function delegatedMailingListUnsubscribed(string $currentUserId, string $effectiveUserId, int $messageId): void {
		$this->logDelegated($currentUserId, $effectiveUserId, 'mail.delegated_mailing_list.unsubscribed', '%s unsubscribed from mailing list: %s on behalf of %s', [
			'messageId' => $messageId,
		]);
	}

	private function logAccountChange(string $operation, string $change, MailAccount $account): void {
		if ($account->isJmap()) {
			$this->log($operation, 'Mail account %s for "%s" of user "%s" was ' . $change . ' with JMAP server "%s"', [
				'accountId' => $account->getId(),
				'emailAddress' => $account->getEmail(),
				'owner' => $account->getUserId(),
				'jmapHost' => $account->getInboundHost(),
			]);
			return;
		}
		$this->log($operation, 'Mail account %s for "%s" of user "%s" was ' . $change . ' with IMAP server "%s", SMTP server "%s" and authentication "%s"', [
			'accountId' => $account->getId(),
			'emailAddress' => $account->getEmail(),
			'owner' => $account->getUserId(),
			'imapHost' => $account->getInboundHost(),
			'smtpHost' => $account->getOutboundHost() ?? '',
			'authMethod' => $account->getAuthMethod() ?? MailAccount::DEFAULT_AUTH_METHOD,
		]);
	}

	private function logProvisioningChange(string $operation, string $change, Provisioning $provisioning): void {
		$this->log($operation, 'Mail provisioning configuration %s for domain "%s" was ' . $change . ' with IMAP server "%s" and SMTP server "%s"', [
			'provisioningId' => $provisioning->getId(),
			'provisioningDomain' => $provisioning->getProvisioningDomain(),
			'imapHost' => $provisioning->getImapHost(),
			'smtpHost' => $provisioning->getSmtpHost(),
		]);
	}

	private function logOidcProviderChange(string $operation, string $change, OidcProvider $provider): void {
		$this->log($operation, 'OIDC provider %s "%s" for email domain "%s" with client "%s" was ' . $change, [
			'providerId' => $provider->getId(),
			'name' => $provider->getName(),
			'emailDomain' => $provider->getEmailDomain(),
			'clientId' => $provider->getClientId(),
		]);
	}

	/**
	 * Logs an action of a delegate, nothing when the owner acted
	 *
	 * @param string $message the delegate fills its first placeholder and the owner its last one
	 * @param array<string, string|int> $parameters
	 */
	private function logDelegated(string $currentUserId, string $effectiveUserId, string $operation, string $message, array $parameters): void {
		if ($currentUserId === $effectiveUserId) {
			return;
		}
		$this->log($operation, $message, ['delegate' => $currentUserId] + $parameters + ['owner' => $effectiveUserId]);
	}

	/**
	 * The operation is only passed on to servers whose event supports it (Nextcloud 36+)
	 *
	 * @param array<string, string|int> $parameters
	 */
	private function log(string $operation, string $message, array $parameters): void {
		$arguments = [$message, $parameters, false];
		if (method_exists(CriticalActionPerformedEvent::class, 'getOperation')) {
			$arguments[] = $operation;
		}
		$this->eventDispatcher->dispatchTyped(new CriticalActionPerformedEvent(...$arguments));
	}
}
