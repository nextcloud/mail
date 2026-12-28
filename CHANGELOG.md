## [5.13.9](https://github.com/nextcloud/mail/compare/v5.13.8...v5.13.9) (2026-12-28)


### Bug Fixes

* **attachments:** use the original mail's account to forward ([ea9ad24](https://github.com/nextcloud/mail/commit/ea9ad247e0c667bed6aeba0cbdc737df5f18cdde))
* **composer:** insert the smart reply only once ([2482710](https://github.com/nextcloud/mail/commit/2482710a2c862ae04d44dc9c6ad70261a35e657d)), closes [#14485](https://github.com/nextcloud/mail/issues/14485) [#14488](https://github.com/nextcloud/mail/issues/14488)
* **delegation:** load proxied images in shared mailboxes ([843e606](https://github.com/nextcloud/mail/commit/843e606bc7cd0cca6c48180d39c95fb7086d799a))
* **deps:** Fix npm audit ([f1a9773](https://github.com/nextcloud/mail/commit/f1a9773f0f88c07aaed817994fb485b1d745a424))
* **imap:** carry the Horde fix for rejected stores in a patch ([044f1c2](https://github.com/nextcloud/mail/commit/044f1c2faa15935607d944af341bf90edab50a48)), closes [#14355](https://github.com/nextcloud/mail/issues/14355)
* **imap:** keep tag deletion and snooze wake-up working on rejected flags ([4585e4b](https://github.com/nextcloud/mail/commit/4585e4b571d8898487e7d0b6e48e3bb40ce4b0e2)), closes [#14355](https://github.com/nextcloud/mail/issues/14355)
* **imap:** only ignore a server rejection when removing tags and waking snoozed messages ([0bdff5e](https://github.com/nextcloud/mail/commit/0bdff5e4af2eb1378d88346f361884a3baee2704)), closes [#14355](https://github.com/nextcloud/mail/issues/14355)
* **imap:** send a client ID to NetEase servers ([5b1fed2](https://github.com/nextcloud/mail/commit/5b1fed2fe4528992dab50852e1fbc7fdbd08c38d))
* **imap:** skip previously marked important messages during classification ([960bfa2](https://github.com/nextcloud/mail/commit/960bfa267ca2f799025279f3d3fb0a8361d5a40d))
* **imap:** stop caching flag changes the server rejected ([3eec21f](https://github.com/nextcloud/mail/commit/3eec21f7d148a080a50b4459a1a1172d2c7ec205)), closes [#14328](https://github.com/nextcloud/mail/issues/14328) [#14355](https://github.com/nextcloud/mail/issues/14355)
* keep non-ASCII file names of text attachments ([1d5858b](https://github.com/nextcloud/mail/commit/1d5858bdf637a0fd5cc9f835cfb283c4d329d290))
* **l10n:** Update translations from Transifex ([b57a32a](https://github.com/nextcloud/mail/commit/b57a32a1bebe2b8cebda3d9f1d23fcc1f1c40f44))
* **l10n:** Update translations from Transifex ([a4f4ebf](https://github.com/nextcloud/mail/commit/a4f4ebf2a3a440d1430001528d9b5057ad3124dd))
* **l10n:** Update translations from Transifex ([938f411](https://github.com/nextcloud/mail/commit/938f411c1cc1f82c2815c8d04397aced22b363ab))
* **l10n:** Update translations from Transifex ([b8ef65d](https://github.com/nextcloud/mail/commit/b8ef65d5380a163fafeb990edc86d3b23a973bab))
* **l10n:** Update translations from Transifex ([95fc6ac](https://github.com/nextcloud/mail/commit/95fc6ac4d2dbcf7da465b85549322c1d1e137d46))
* **l10n:** Update translations from Transifex ([97507e0](https://github.com/nextcloud/mail/commit/97507e0cf3b7cc1ac897c4c7568c467882eb7c19))
* **sync:** run a partial sync for an init request on a cached mailbox ([bc89c45](https://github.com/nextcloud/mail/commit/bc89c45a54b1501e74c90a3431f0b2ad7968f84b))
* **ui:** load priority inbox sections when their initial sync is locked ([816b408](https://github.com/nextcloud/mail/commit/816b408738832b7a802a363acade26dd9d443e1f)), closes [#13846](https://github.com/nextcloud/mail/issues/13846)



## [5.13.8](https://github.com/nextcloud/mail/compare/v5.13.7...v5.13.8) (2026-12-22)


### Bug Fixes

* **ai:** keep mailbox sync running when a message cannot be summarized ([c202a2f](https://github.com/nextcloud/mail/commit/c202a2fcf05c4ec2ef31eb09ac47d814833555e5)), closes [#14629](https://github.com/nextcloud/mail/issues/14629)
* **attachments:** truncate long attachment file names ([8b1bbd6](https://github.com/nextcloud/mail/commit/8b1bbd612903055d93f2c610aebe92a8a8f898fb))
* **avatar:** skip gravatar for addresses it rejects ([b4089ac](https://github.com/nextcloud/mail/commit/b4089acc6f4b383019fef913ed9eb7d5d704b410)), closes [#13314](https://github.com/nextcloud/mail/issues/13314)
* **composer:** keep the draft id when saving a draft fails ([aff38f7](https://github.com/nextcloud/mail/commit/aff38f793fde341f3693087e05357fd18753ccaf))
* **composer:** pass the latest text on before it is read ([8a3b193](https://github.com/nextcloud/mail/commit/8a3b19372d9117a4c7073ba48fff562e868d282a))
* **context_chat:** import every mailbox again after a wipe ([9190298](https://github.com/nextcloud/mail/commit/9190298b26d6fe019349ac434772c9f147d1c266))
* **context_chat:** import mailboxes that have no task ([76528f1](https://github.com/nextcloud/mail/commit/76528f1ae824f16abed94f35be991cafa86f92e7))
* **context_chat:** re-import mailboxes reset during the job ([95c4671](https://github.com/nextcloud/mail/commit/95c467120803fca13c0bd3c6732e43ec63636f9d))
* **context_chat:** Reschedule indexing upon triggerInitialImport call ([69e6d93](https://github.com/nextcloud/mail/commit/69e6d936fc337e7ae01cb384bc6c2cd846980e34))
* **context_chat:** submit the first message of each new batch ([96aef61](https://github.com/nextcloud/mail/commit/96aef61f2a4d82dba44b0b31cfd0e13dda054963))
* **db:** avoid deadlocks between preview data writes ([887159e](https://github.com/nextcloud/mail/commit/887159e3f2140f8e61fbb8145435e6de89584e1f))
* **db:** compare new messages against all known ids ([d9aa56e](https://github.com/nextcloud/mail/commit/d9aa56e530f5970b28b8757d7cbd2de6fdc636c8)), closes [#13699](https://github.com/nextcloud/mail/issues/13699)
* **deps:** bump bytestream/horde-imap-client from ^2.34.1 to ^2.34.8 ([5ddce2a](https://github.com/nextcloud/mail/commit/5ddce2af136a7b2a6f4c920790bf0b66554f3657))
* **deps:** Fix npm audit ([3b8a772](https://github.com/nextcloud/mail/commit/3b8a772d9f695ae071ab35ed610e25ee2adf0274))
* **dns:** Update public suffix list ([30307ba](https://github.com/nextcloud/mail/commit/30307ba7e44cc623ee8e5baca6c2d6d3ee6cf454))
* **html:** drop style blocks the css parser rejects ([59407ed](https://github.com/nextcloud/mail/commit/59407ed85a6e099ddd1dedd2b3e99413ae784d54))
* **imap:** do not repeat a refused login ([5cc1538](https://github.com/nextcloud/mail/commit/5cc15386ec58016c330a4923641fe22027cb747e))
* **imap:** keep the reason of a rate limited login ([1f65a1c](https://github.com/nextcloud/mail/commit/1f65a1cec9eaa4b0a80cb021c1945554864b2f64))
* **l10n:** Update translations from Transifex ([c933c2e](https://github.com/nextcloud/mail/commit/c933c2e62add406a85d95c37d4ceb6f4329d6b4d))
* **l10n:** Update translations from Transifex ([c02c2e1](https://github.com/nextcloud/mail/commit/c02c2e12de882fc96823e55bdb838871742c4c9b))
* **l10n:** Update translations from Transifex ([7985b77](https://github.com/nextcloud/mail/commit/7985b774b298c02a748bfab4cd43ba9c63db36b7))
* **l10n:** Update translations from Transifex ([d523729](https://github.com/nextcloud/mail/commit/d523729b1f0d200c8718520c7057b83e24e6463b))
* **l10n:** Update translations from Transifex ([ae35b92](https://github.com/nextcloud/mail/commit/ae35b9237e587949ee8ead83d933ce938f0278aa))
* **l10n:** Update translations from Transifex ([1b92b46](https://github.com/nextcloud/mail/commit/1b92b469055c25079266feff5241adb2da3ecc9e))
* **phishing:** only warn when the sender name fully matches a contact ([3113067](https://github.com/nextcloud/mail/commit/3113067ced1ede6edc40edf848f4ad8ce5f9d044)), closes [#14692](https://github.com/nextcloud/mail/issues/14692)
* **provisioning:** disable accounts by their stored password ([fb772b1](https://github.com/nextcloud/mail/commit/fb772b1a0db8da613fbe82ca5c0aa3e3f57ec690)), closes [#13807](https://github.com/nextcloud/mail/issues/13807)
* **sync:** keep every message of a thread in the singleton view ([e1848ac](https://github.com/nextcloud/mail/commit/e1848ac5301fccf43e03444b407afdddd7ac77c8))
* **sync:** log unreachable mail servers of the repair sync at info ([f7a0903](https://github.com/nextcloud/mail/commit/f7a0903ca1d0a408657612cc92fcce949feeba15))
* **sync:** reset the mailbox cache in one transaction ([60d1500](https://github.com/nextcloud/mail/commit/60d1500657f80f6246c31e1b085a2908648d483e))
* **sync:** store the sync token read before fetching ([463b749](https://github.com/nextcloud/mail/commit/463b749ac3d11ed9240fbac17d0422ae1e382430)), closes [#10711](https://github.com/nextcloud/mail/issues/10711)
* **tasks:** use the app version in the PRODID ([f384840](https://github.com/nextcloud/mail/commit/f384840ad72e2eebe841f3418b28b584019cbb78))
* **ui:** keep unchanged drafts when closing them ([c9e5f3f](https://github.com/nextcloud/mail/commit/c9e5f3f0e1abe4535ba4629d28e2fc6a49324969)), closes [#13283](https://github.com/nextcloud/mail/issues/13283)
* **ui:** mark every inbox as read from the unified inbox ([8f8f32b](https://github.com/nextcloud/mail/commit/8f8f32bb013b53906fd57d0e2ead0ccca2dc976f)), closes [#3487](https://github.com/nextcloud/mail/issues/3487) [#2686](https://github.com/nextcloud/mail/issues/2686) [#14689](https://github.com/nextcloud/mail/issues/14689)
* **ui:** remember the composer size after a reload ([9d686d6](https://github.com/nextcloud/mail/commit/9d686d6641f67872338ebf833f5fe9cdc4b8c02b))
* **ui:** remember the reply position after a reload ([e887d41](https://github.com/nextcloud/mail/commit/e887d413e141ae351132e13e96f7514f26dceca9))
* **ui:** reset the clear cache state when clearing fails ([333b2e4](https://github.com/nextcloud/mail/commit/333b2e4aba29228177f065b7bbc84e5b8afd03c9))
* **ui:** show new messages after a search is cleared ([74e6fb4](https://github.com/nextcloud/mail/commit/74e6fb433ac4dc8561e1bf8bcb91967124f48553))
* **ui:** start bottom replies below the quote ([ac886ab](https://github.com/nextcloud/mail/commit/ac886ab289474cee336942242b06b986f69eb5e2))



## [5.13.7](https://github.com/nextcloud/mail/compare/v5.13.6...v5.13.7) (2026-12-15)


### Bug Fixes

* **autoconfig:** skip the MX host and ask the ISPDB first ([45cb5ae](https://github.com/nextcloud/mail/commit/45cb5ae1d16f7d5fdcc12a696a6a26b73c8649d1)), closes [#14505](https://github.com/nextcloud/mail/issues/14505) [#14472](https://github.com/nextcloud/mail/issues/14472)
* **composer:** keep invitations when forwarding ([56680a6](https://github.com/nextcloud/mail/commit/56680a6938cc9cc72c7244fed48d27bbce84f6e0))
* **db:** apply the search limit across all chunks of ids ([6d22415](https://github.com/nextcloud/mail/commit/6d22415a7e83da248d018f5f795ed744f2bbaf3c)), closes [#14363](https://github.com/nextcloud/mail/issues/14363)
* **deps:** Fix npm audit ([f3dd466](https://github.com/nextcloud/mail/commit/f3dd46684a812adf4990ae4f67688cd4e2273d9a))
* **imap:** keep parent levels without a mailbox of their own ([27cf3d6](https://github.com/nextcloud/mail/commit/27cf3d652cc95d58e6344dde8f8ed94014f81966)), closes [#13368](https://github.com/nextcloud/mail/issues/13368)
* **imip:** let more options close again ([7422d94](https://github.com/nextcloud/mail/commit/7422d9459ee1fe49aefe58117401fd43875317b0))
* **imip:** link the labels of more options to their fields ([6a2261b](https://github.com/nextcloud/mail/commit/6a2261b66baf22b90f48d53a6d02c73c3a8e8ab1))
* **imip:** show the target calendar if there is only one ([e6734f2](https://github.com/nextcloud/mail/commit/e6734f2777b3a636994b9567cd255e53e619c48f))
* **l10n:** Update translations from Transifex ([f6ba42d](https://github.com/nextcloud/mail/commit/f6ba42d8348fe4c3df7aa46769a604df18d1d2c0))
* **l10n:** Update translations from Transifex ([903302c](https://github.com/nextcloud/mail/commit/903302cca98c65b15709d59e384bd0c07334ae9a))
* **l10n:** Update translations from Transifex ([87b016e](https://github.com/nextcloud/mail/commit/87b016e4a464dc0811f1f9896bf711574a272f99))
* **l10n:** Update translations from Transifex ([a559a99](https://github.com/nextcloud/mail/commit/a559a99bbcfa82957f1d96738c4bfcced733ed66))
* **l10n:** Update translations from Transifex ([196bd2b](https://github.com/nextcloud/mail/commit/196bd2b7823c5b1cd9035bb5ff949e9757e7fcff))
* **l10n:** Update translations from Transifex ([021b609](https://github.com/nextcloud/mail/commit/021b60954eafb0d006c0b326db010310e4ee7381))
* **oauth:** report a blocked sign-in pop-up ([e9b65b5](https://github.com/nextcloud/mail/commit/e9b65b52c449924fc5dbc432c5eb45164da648c4)), closes [#14583](https://github.com/nextcloud/mail/issues/14583) [#14583](https://github.com/nextcloud/mail/issues/14583) [#14472](https://github.com/nextcloud/mail/issues/14472)
* **provisioning:** update the password on login and password change ([a751d8c](https://github.com/nextcloud/mail/commit/a751d8cc144eb9c175bfc361416e517cdff78850)), closes [#14211](https://github.com/nextcloud/mail/issues/14211)
* **smime:** decrypt with any of the user's private keys ([22a9b95](https://github.com/nextcloud/mail/commit/22a9b956c1b540b1297f5323789144aeaf17851f)), closes [#12670](https://github.com/nextcloud/mail/issues/12670)
* **sync:** log unreachable mail servers at info level ([88d80d0](https://github.com/nextcloud/mail/commit/88d80d04040e8aa9d170568ba54cf007692678df)), closes [#10409](https://github.com/nextcloud/mail/issues/10409)
* **ui:** don't open folders that can't hold messages ([ef8381d](https://github.com/nextcloud/mail/commit/ef8381dd8926d8b2729a20794495dc5b19be8831)), closes [#13792](https://github.com/nextcloud/mail/issues/13792)
* **ui:** keep sub-folders and loaded messages when a folder is updated ([4c83260](https://github.com/nextcloud/mail/commit/4c8326024e604f1eb9e51e6c444c4f5d8543c09e))
* **ui:** prevent priority inbox overlap ([13bf645](https://github.com/nextcloud/mail/commit/13bf645abf38f477b7d62f72f9825d6679b4f9f2))


### Performance Improvements

* **messages:** cache sanitized HTML in getHtmlBody on a miss ([edb4ce5](https://github.com/nextcloud/mail/commit/edb4ce5735bec8d5ef8cf35a643ea5643b157c39)), closes [#14366](https://github.com/nextcloud/mail/issues/14366)



## [5.13.6](https://github.com/nextcloud/mail/compare/v5.13.5...v5.13.6) (2026-12-09)


### Bug Fixes

* **composer:** keep unrelated outbox mails out of the open composer ([09f41d1](https://github.com/nextcloud/mail/commit/09f41d11b98647f9939e4ea383ec8e12bff7ba34))
* **db:** widen IMAP, SMTP and Sieve user columns to 255 ([aad1a14](https://github.com/nextcloud/mail/commit/aad1a149b71fb77154d0bb40a93e7618d22477a2)), closes [#14319](https://github.com/nextcloud/mail/issues/14319) [#5762](https://github.com/nextcloud/mail/issues/5762) [#9978](https://github.com/nextcloud/mail/issues/9978)
* **deps:** bump dompurify from ^3.4.15 to v3.5.0 ([39e7351](https://github.com/nextcloud/mail/commit/39e7351394d56f7cef7743956d6ab8219654bda3))
* **deps:** bump node-forge from ^1.4.0 to v1.4.4 ([20f669c](https://github.com/nextcloud/mail/commit/20f669ccdb77da91ee1e6135de92af4eb4ca62a6))
* **deps:** Fix npm audit ([02c22ce](https://github.com/nextcloud/mail/commit/02c22ce6ef65f118098bd45679636e70b5211f57))
* **dns:** Update public suffix list ([24c2337](https://github.com/nextcloud/mail/commit/24c2337675cf2da537226c52a1fd7c021982a2ff))
* do not type again password on account update ([24c1afe](https://github.com/nextcloud/mail/commit/24c1afec4c0b7ed47803c30f34eb3edf9d913cbe))
* **html:** keep the text of nested links ([3d940ce](https://github.com/nextcloud/mail/commit/3d940ceb58fa6068763b7aac6cb43c3adbcdb94e)), closes [#14282](https://github.com/nextcloud/mail/issues/14282)
* **imap:** only guess special use for top-level mailboxes ([523c5b6](https://github.com/nextcloud/mail/commit/523c5b6f8ec6e377bdd9712764509c76b2e103af)), closes [#4042](https://github.com/nextcloud/mail/issues/4042) [#4404](https://github.com/nextcloud/mail/issues/4404)
* **imap:** reset the rate limit after a login ([5d4af18](https://github.com/nextcloud/mail/commit/5d4af186725796678b49d1c40151ada7de23c7e8))
* **l10n:** Update translations from Transifex ([bbcc1f3](https://github.com/nextcloud/mail/commit/bbcc1f35f7010a2f5f18c708636f81786f976b01))
* **l10n:** Update translations from Transifex ([960e023](https://github.com/nextcloud/mail/commit/960e0232c48a09a6d97a9d2f3bf7c0d7195c6556))
* **l10n:** Update translations from Transifex ([4a82fca](https://github.com/nextcloud/mail/commit/4a82fcac81f0c0da97068964d38bf6ecfea9647b))
* **l10n:** Update translations from Transifex ([bd67244](https://github.com/nextcloud/mail/commit/bd672448f85111ccfafde6d43f3a305e8923d3ef))
* **l10n:** Update translations from Transifex ([a5744cc](https://github.com/nextcloud/mail/commit/a5744cc04f33a718f33707fe621fa5c71a177006))
* **l10n:** Update translations from Transifex ([d3a86f6](https://github.com/nextcloud/mail/commit/d3a86f6e2a1e37446ed3775e68fb77ab5e6f9bc7))
* **l10n:** Update translations from Transifex ([bee8992](https://github.com/nextcloud/mail/commit/bee89924563d811b2686a008a3982dc5ccc38357))
* **l10n:** Update translations from Transifex ([7c7c872](https://github.com/nextcloud/mail/commit/7c7c8720a77dbb409b692f51c9104b513afc76dd))
* **oauth:** treat a cleared Microsoft tenant ID as common ([39b5842](https://github.com/nextcloud/mail/commit/39b5842fdef969823385abe100d398fbd75f51c2))
* **outbox:** stop retrying a failing message after a day ([eb62fd0](https://github.com/nextcloud/mail/commit/eb62fd0668d23152afdedf66d77b2dfaf92787cf)), closes [#8166](https://github.com/nextcloud/mail/issues/8166) [#10591](https://github.com/nextcloud/mail/issues/10591)
* restore previous reply-to header handling behaviour ([1af03b3](https://github.com/nextcloud/mail/commit/1af03b3f21fa73a0916ca07c4cfe7f1b07bb409d))
* **sieve:** fix handling of empty existing sieve scripts ([392921b](https://github.com/nextcloud/mail/commit/392921b0340d8436f34f0870f5fe260fa701afad))
* **sync:** check the sync locks before connecting to the mail server ([f1b1520](https://github.com/nextcloud/mail/commit/f1b152043a6341de51d32803b502e59cd3c6558f))
* **sync:** return the first page to a client without a list ([72d72a9](https://github.com/nextcloud/mail/commit/72d72a93727f49f7dabee980a552fb738f5c86cc)), closes [#14242](https://github.com/nextcloud/mail/issues/14242)
* **sync:** show when an account cannot log in ([dd2d59e](https://github.com/nextcloud/mail/commit/dd2d59eb92bf6ba50e7e48b1d8247132673dc715)), closes [#14431](https://github.com/nextcloud/mail/issues/14431)
* **sync:** treat messages flagged deleted as vanished ([e3d575b](https://github.com/nextcloud/mail/commit/e3d575bbf3cd6a2e3a6987486349ecc17154febb)), closes [#5651](https://github.com/nextcloud/mail/issues/5651) [#2216](https://github.com/nextcloud/mail/issues/2216)
* **threads:** find unread messages inside threads ([f5ddff2](https://github.com/nextcloud/mail/commit/f5ddff2220e084f0f668416e065b482400b09cb8)), closes [#7551](https://github.com/nextcloud/mail/issues/7551) [#10579](https://github.com/nextcloud/mail/issues/10579) [#10555](https://github.com/nextcloud/mail/issues/10555)
* **ui:** check sender trust when a message is opened ([ac9bffd](https://github.com/nextcloud/mail/commit/ac9bffd416a28f0c2869a65bc6bc198f2cf9eaaf)), closes [#5139](https://github.com/nextcloud/mail/issues/5139)
* **ui:** hide All Mail and Starred copies in threads ([84a9e0b](https://github.com/nextcloud/mail/commit/84a9e0b122d806ef667a8f10f6801a6718d607ae)), closes [#6380](https://github.com/nextcloud/mail/issues/6380)
* **ui:** keep the read receipt note after a reload ([7e552d2](https://github.com/nextcloud/mail/commit/7e552d22a4c46a4daf7f2d17064f01005a7a420d))
* **ui:** load priority inbox sections that mount later ([26e4d2c](https://github.com/nextcloud/mail/commit/26e4d2cef3acf878cf96c191fa38e0c00cf33a33)), closes [#10426](https://github.com/nextcloud/mail/issues/10426)
* **ui:** only offer Create mail filter for accounts with Sieve ([3c69a3d](https://github.com/nextcloud/mail/commit/3c69a3d80c6ef88e1066d4573e9bf1fee0f7eed2))
* **ui:** overlapping recipients in mail composer ([23e7106](https://github.com/nextcloud/mail/commit/23e71068004210ce24bb42fd4ed2b09677f545f9))
* **ui:** scroll the message list to the message opened by keyboard ([4876897](https://github.com/nextcloud/mail/commit/48768970202be14314502680f1b442e0dbd8c053)), closes [#4798](https://github.com/nextcloud/mail/issues/4798)
* **ui:** select a range on shift click of compact checkbox ([2ad0907](https://github.com/nextcloud/mail/commit/2ad09078ad493904ca8384d597e948168b96323e))
* **ui:** store unsubscribe emails in the outbox before sending ([22c9a5a](https://github.com/nextcloud/mail/commit/22c9a5a3c8002398eae676ebc55024cc0ca68656))


### Performance Improvements

* **tags:** add index on mail_message_tags.tag_id ([#14453](https://github.com/nextcloud/mail/issues/14453)) ([428863b](https://github.com/nextcloud/mail/commit/428863b12f6943c0e310030b945a7a61af1ef7c0))



## [5.13.5](https://github.com/nextcloud/mail/compare/v5.13.4...v5.13.5) (2026-12-01)


### Bug Fixes

* **composer:** insert share links for all picked files ([d9b3184](https://github.com/nextcloud/mail/commit/d9b318464c6446c732591a9038da4d8c823bd2d3))
* **db:** keep live recipients when deleting orphaned messages ([2a4ee07](https://github.com/nextcloud/mail/commit/2a4ee0791b314397f7cbeff2f59c1992e54e22ef))
* **db:** widen signature columns on fresh installs ([e91b070](https://github.com/nextcloud/mail/commit/e91b0706b69360763ee2dd0f76bd9c8ce6445b71))
* **deps:** bump ckeditor5 to ~48.5.3 ([#14292](https://github.com/nextcloud/mail/issues/14292)) ([77624ad](https://github.com/nextcloud/mail/commit/77624ad9bc80379e7c582430809adc914b3384ac)), closes [#13960](https://github.com/nextcloud/mail/issues/13960)
* **deps:** Fix npm audit ([#14297](https://github.com/nextcloud/mail/issues/14297)) ([86ed851](https://github.com/nextcloud/mail/commit/86ed85173aa8d735d9e034743550161fbe276f27))
* handle mixed case for charset names ([5838f8c](https://github.com/nextcloud/mail/commit/5838f8c14b41679b12f38256bea8f9bca2a3bfe9))
* **html:** only treat an unquoted "-- " line as signature delimiter ([31184f4](https://github.com/nextcloud/mail/commit/31184f4f6cd846b7fe8b1912cfa5cfa909302a7d)), closes [#6069](https://github.com/nextcloud/mail/issues/6069)
* **imip:** keep the iTIP method when forwarding an invitation ([#14247](https://github.com/nextcloud/mail/issues/14247)) ([a2a0080](https://github.com/nextcloud/mail/commit/a2a0080e93d990bd55e863655da235b6b3ee69c1))
* **l10n:** Update translations from Transifex ([4b0ed09](https://github.com/nextcloud/mail/commit/4b0ed09b0a10f4596f068a84bb421ea19559294e))
* **l10n:** Update translations from Transifex ([8e3a469](https://github.com/nextcloud/mail/commit/8e3a469e8240fb0cca252145dec8b3ee52679d2b))
* **l10n:** Update translations from Transifex ([fe92d07](https://github.com/nextcloud/mail/commit/fe92d07ba0a89173338f842ae96c67e0d9805aa0))
* **l10n:** Update translations from Transifex ([3fba112](https://github.com/nextcloud/mail/commit/3fba1120bb4aa1a99ceddd1014bdfd0b61c48cd3))
* **l10n:** Update translations from Transifex ([01e60b8](https://github.com/nextcloud/mail/commit/01e60b809ac74a9f46666b32e5f1796633f6e341))
* **l10n:** Update translations from Transifex ([686dc54](https://github.com/nextcloud/mail/commit/686dc54423b9a61e6239316c9b50771b90d72c1b))
* **l10n:** Update translations from Transifex ([a56721f](https://github.com/nextcloud/mail/commit/a56721f96333c2dd673fad78edfd6274839ae809))
* **outbox:** tell the user why sending a message failed ([93bcfe3](https://github.com/nextcloud/mail/commit/93bcfe31aa8dd0f3dbee3743664a36e87eee6d65)), closes [#9840](https://github.com/nextcloud/mail/issues/9840) [#10591](https://github.com/nextcloud/mail/issues/10591) [#9498](https://github.com/nextcloud/mail/issues/9498) [#9840](https://github.com/nextcloud/mail/issues/9840) [#10591](https://github.com/nextcloud/mail/issues/10591)
* **smime:** load parts of detached signed messages on demand ([d61d4f4](https://github.com/nextcloud/mail/commit/d61d4f41e3b01d0b435268a1736874b3465ca727))
* **smtp:** use the SMTP user as XOAUTH2 identity ([4ae82a5](https://github.com/nextcloud/mail/commit/4ae82a5772a00a1d8d3ed3eef40cf71f00a2fd8e))
* **sync:** analyze message previews in chunks ([9d7836f](https://github.com/nextcloud/mail/commit/9d7836f8733defe16facafef9729c32737566d64)), closes [#13391](https://github.com/nextcloud/mail/issues/13391)
* **sync:** answer a repair of a locked mailbox with 409 ([bcb2fa5](https://github.com/nextcloud/mail/commit/bcb2fa5f721a3bbc945528ce16ed8231b4fd6162)), closes [#14339](https://github.com/nextcloud/mail/issues/14339)
* **sync:** don't fetch new messages again as changed ([e6ab497](https://github.com/nextcloud/mail/commit/e6ab49784f0eca045ebd2a7e144db36f1c03761f)), closes [#13778](https://github.com/nextcloud/mail/issues/13778)
* **sync:** fetch partial sync messages in chunks ([d9c39d1](https://github.com/nextcloud/mail/commit/d9c39d1e59a82307f65fb5f9b7551458dccf0dd8)), closes [#13778](https://github.com/nextcloud/mail/issues/13778)
* **sync:** keep the sync locks while a long sync runs ([70152e9](https://github.com/nextcloud/mail/commit/70152e98066d689fe30859c3b98534bc2e450264))
* **ui:** delete selected threads one after another ([22ed41f](https://github.com/nextcloud/mail/commit/22ed41fc147b04ed072d5ac226a1394d1c668538)), closes [#10280](https://github.com/nextcloud/mail/issues/10280)
* **ui:** keep basic search when closing search modal ([6729226](https://github.com/nextcloud/mail/commit/6729226805c7bdb16dc079cfa166dd90978c2ee0)), closes [#13099](https://github.com/nextcloud/mail/issues/13099) [#10758](https://github.com/nextcloud/mail/issues/10758) [#11251](https://github.com/nextcloud/mail/issues/11251)
* **ui:** nest special-use mailboxes below their ordinary parents ([6470562](https://github.com/nextcloud/mail/commit/64705622c565a318aa81c88f5adfd351dd861f3a))
* **ui:** show "Mark not spam" for unflagged junk messages ([15f1525](https://github.com/nextcloud/mail/commit/15f15257e2dea4dd25f89d5ceae5c58b0251e500)), closes [#13815](https://github.com/nextcloud/mail/issues/13815) [#11168](https://github.com/nextcloud/mail/issues/11168)
* updating existing account clashes with itself ([f0e398c](https://github.com/nextcloud/mail/commit/f0e398ccdddb31ec78d14e4dba997a3d6918f3f3))


### Performance Improvements

* stream uploaded files instead of buffering ([c4351ad](https://github.com/nextcloud/mail/commit/c4351ad07312c2b59b7c342ba1cb54f76a2db82b))



## [5.13.4](https://github.com/nextcloud/mail/compare/v5.13.3...v5.13.4) (2026-11-24)


### Bug Fixes

* **attachments:** preview PDFs with generic MIME type ([6514ef3](https://github.com/nextcloud/mail/commit/6514ef3fedf11e959ec80b22a987bf3a6b4e10de))
* **calendar:** only offer writable event calendars for import ([521bc50](https://github.com/nextcloud/mail/commit/521bc50934c530fd4f68aa158520b7bd4855eec7))
* **deeplink:** encode message-id as base64url for deep links ([c47b1da](https://github.com/nextcloud/mail/commit/c47b1da1669015ac02bf342950601f62b9fef251)), closes [#13970](https://github.com/nextcloud/mail/issues/13970)
* **dkim:** handle DNS key records without a public key ([efd879c](https://github.com/nextcloud/mail/commit/efd879c6fa1efd4f63f8af8f89692d3002112bdd))
* **imap:** detect iMIP when method= param is missing ([1ba2ac8](https://github.com/nextcloud/mail/commit/1ba2ac8e0ce8f75d9f3bfb8e9ce56fd12900bf73))
* **l10n:** Update translations from Transifex ([25f4ad6](https://github.com/nextcloud/mail/commit/25f4ad647bfe7d87405e7a7a6eac881c4fb8775c))
* **l10n:** Update translations from Transifex ([53c1ce6](https://github.com/nextcloud/mail/commit/53c1ce64b592114a48a74ef094f49591d641a0fb))
* **l10n:** Update translations from Transifex ([391bd80](https://github.com/nextcloud/mail/commit/391bd80b98dc2ddbc95caf808d7a10669f482113))
* **l10n:** Update translations from Transifex ([cb6456f](https://github.com/nextcloud/mail/commit/cb6456f4536cba7aff463e962efb663d200bf11d))
* **l10n:** Update translations from Transifex ([ab0798e](https://github.com/nextcloud/mail/commit/ab0798e554c43a43effa93d777155b94cb2e4fc7))
* **l10n:** Update translations from Transifex ([2811e7d](https://github.com/nextcloud/mail/commit/2811e7d9c9a0ca418edd753f704ba06de9c5ea4f))
* **l10n:** Update translations from Transifex ([9af5657](https://github.com/nextcloud/mail/commit/9af5657dc73acff42298d134f176a29ee723526f))
* **settings:** translate the Messages section heading ([16e130c](https://github.com/nextcloud/mail/commit/16e130c5cb1f46609d0554155029caf50bb0840f))
* **sync:** don't return the mailbox as new messages from the initial sync ([529e865](https://github.com/nextcloud/mail/commit/529e865341f0df2b0eac0d4b54d6b657713b7a52))
* **ui:** group envelopes by calendar week ([b974c8e](https://github.com/nextcloud/mail/commit/b974c8efbee3eb7836cc58f00f3ffd5a6f98a753))
* **ui:** make tag labels readable on their background ([8a420c6](https://github.com/nextcloud/mail/commit/8a420c6e2c5c7a1db57bbfa1dee4a101ca172dff))



## [5.13.3](https://github.com/nextcloud/mail/compare/v5.13.2...v5.13.3) (2026-11-17)


### Bug Fixes

* **composer:** load CKEditor translations from dist ([5e55f28](https://github.com/nextcloud/mail/commit/5e55f282c698199e0cc79e6808d51165109cdcbd))
* **deps:** bump node-forge from ^1.4.0 to v1.4.3 ([278d005](https://github.com/nextcloud/mail/commit/278d005af6f818e5b0be2438409ac9792435cea4))
* **dns:** Update public suffix list ([da7cd0e](https://github.com/nextcloud/mail/commit/da7cd0e9a0ada5eeaa7783120db9b4e0058293e4))
* **imap:** ensure findNewIds subquery boundary never returns NULL ([1e7c011](https://github.com/nextcloud/mail/commit/1e7c01153c415fc72d26eea47cb23d290545b31e)), closes [#4479](https://github.com/nextcloud/mail/issues/4479)
* **imip:** show the component that was edited last ([78eef37](https://github.com/nextcloud/mail/commit/78eef3794b0d0dad9b9d51ea3fe8e43ad09c352d))
* **integration:** don't return null on clientId ([#14046](https://github.com/nextcloud/mail/issues/14046)) ([#14137](https://github.com/nextcloud/mail/issues/14137)) ([865a55d](https://github.com/nextcloud/mail/commit/865a55d768a57641040f859445a504f061a0c78e))
* **l10n:** Update translations from Transifex ([08efbc9](https://github.com/nextcloud/mail/commit/08efbc94f2cbce984b760c6d8e47da743096fc84))
* **l10n:** Update translations from Transifex ([87111d2](https://github.com/nextcloud/mail/commit/87111d20c253041828a224ede66864aabe0ad130))
* **l10n:** Update translations from Transifex ([37f3342](https://github.com/nextcloud/mail/commit/37f33422a0c72b7f5fa213a06d96d8dfced5f727))
* **l10n:** Update translations from Transifex ([1b00081](https://github.com/nextcloud/mail/commit/1b0008160f33cd6bd2f6331fd51084f341864eb1))
* **l10n:** Update translations from Transifex ([c5e2306](https://github.com/nextcloud/mail/commit/c5e23062353a833b24e35f557bea19645a8ffb76))
* **l10n:** Update translations from Transifex ([8203f1d](https://github.com/nextcloud/mail/commit/8203f1de2a124f096184282e105c919b53fee232))
* **l10n:** Update translations from Transifex ([f8ace28](https://github.com/nextcloud/mail/commit/f8ace28ffaf74c60d742c9ceb99dba420aae108e))
* **ui:** sort the snoozed mailbox consistently ([7370374](https://github.com/nextcloud/mail/commit/7370374fb6a1a32c57f72c5902d6fa8c56c05657))
* while creating a new account, check for his existance ([6207f7a](https://github.com/nextcloud/mail/commit/6207f7af5705b507f4b6c279f805bc3eb4aaad25))



## [5.13.2](https://github.com/nextcloud/mail/compare/v5.13.1...v5.13.2) (2026-11-10)


### Bug Fixes

* bust browser cache of htmlresponse.js on app update ([fb2b472](https://github.com/nextcloud/mail/commit/fb2b472010be6ba743d05a4d2edee074ce479445))
* **delegation:** restrict account deletion to owner and scope sender alias to account ([bc3dfb9](https://github.com/nextcloud/mail/commit/bc3dfb98eeb1014ffdbe5c22cbbc02cf0db783a3))
* **imip:** lower log level of unprocessable iMIP messages ([eeda484](https://github.com/nextcloud/mail/commit/eeda48417dd30f67a790a6e423e4b461a0ac019f))
* keep aspect ratio of sized images in the message viewer ([8a6ef41](https://github.com/nextcloud/mail/commit/8a6ef41454095d089228ebb9db24772d551a0e3b))
* **l10n:** Update translations from Transifex ([848b06e](https://github.com/nextcloud/mail/commit/848b06e197dba0d2960bf549700c1076e8fc112b))
* **l10n:** Update translations from Transifex ([36e6a7f](https://github.com/nextcloud/mail/commit/36e6a7fe79f1a302ced912d56293b33e7983025c))
* **l10n:** Update translations from Transifex ([b2a1c43](https://github.com/nextcloud/mail/commit/b2a1c4329048bff3713dc498f874eabc118427a3))
* **l10n:** Update translations from Transifex ([9ef4f36](https://github.com/nextcloud/mail/commit/9ef4f36bcbddc7bc0455b4907fd60ab67bf4a708))
* **l10n:** Update translations from Transifex ([972c9c6](https://github.com/nextcloud/mail/commit/972c9c65e52c77fc9908b47ac66cd0b1fd8180a3))
* **l10n:** Update translations from Transifex ([dadb802](https://github.com/nextcloud/mail/commit/dadb802b814fdc7bafce122ace0462cebffcd6ea))
* **l10n:** Update translations from Transifex ([bd35230](https://github.com/nextcloud/mail/commit/bd352300e589efb0ce751992acfabd948dab29fa))
* **sharing:** enforce sharing restrictions for text block shares and group recipients ([27c8cf0](https://github.com/nextcloud/mail/commit/27c8cf0fec8398bb8dd15300411d508ee386c075))
* **ui:** hide itinerary entries of unsupported types ([729de27](https://github.com/nextcloud/mail/commit/729de273a86d2c6dbbbd9d00cfeee6c559c53671))
* **ui:** save the attachment of its own message in a thread ([d9e470f](https://github.com/nextcloud/mail/commit/d9e470f744b75fab810b660f0b87359b75ecd69d))


### Reverts

* Revert "refactor: convert @nextcloud/vue barrel imports to subpath imports" ([4ab5686](https://github.com/nextcloud/mail/commit/4ab5686e31a57ae79ed1d558aa5232a485ad8152))



## [5.13.1](https://github.com/nextcloud/mail/compare/v5.13.0...v5.13.1) (2026-11-03)


### Bug Fixes

* **l10n:** Update translations from Transifex ([3e54bc9](https://github.com/nextcloud/mail/commit/3e54bc96c8ffc57eb7125db04af7c41dce3fa60b))



# [5.13.0](https://github.com/nextcloud/mail/compare/v5.12.0-rc.1...v5.13.0) (2026-11-02)


### Bug Fixes

* **ai:** back off exponentially after failed AI tasks ([#13789](https://github.com/nextcloud/mail/issues/13789)) ([d0466d8](https://github.com/nextcloud/mail/commit/d0466d840dfd80130400f480c0251dcb0de7ce00))
* **ai:** reduce summary tasks queued per user ([859303d](https://github.com/nextcloud/mail/commit/859303dd09bba36c1e81e7a5c708aef7865ce11d))
* **aliases:** sort aliases by domain and localpart in store ([c1c234a](https://github.com/nextcloud/mail/commit/c1c234ab4ab520ed75c2eb1d0020de893bbc6235))
* avatar endpoint doing user enumeration ([ea2d23d](https://github.com/nextcloud/mail/commit/ea2d23df7a3fd169a5cb2de9cda2397ef2dc15da))
* **contacts:** Prevent undefined array key when using ldap_contacts_backend app ([0a58457](https://github.com/nextcloud/mail/commit/0a58457a70fcd73393c959b2c744f6f5ac554385))
* **db:** bind tag ids as integers in tag search ([2ff1805](https://github.com/nextcloud/mail/commit/2ff18055ae4c5777c6716651dd10b6c8c5ad5ed9))
* **db:** Use expression builder for JOIN conditions ([b4e1e15](https://github.com/nextcloud/mail/commit/b4e1e1521f857b5cc74b606ee4600aa2a24cd82a))
* **deps:** bump @nextcloud/calendar-js from ^8.1.6 to ^8.1.7 ([83582a4](https://github.com/nextcloud/mail/commit/83582a474e389581482bb2bda1a872dd5e3b7ed1))
* **deps:** bump @nextcloud/cdav-library from ^2.7.0 to ^2.8.0 ([#13752](https://github.com/nextcloud/mail/issues/13752)) ([fcf21e7](https://github.com/nextcloud/mail/commit/fcf21e7db0b175e6c174c84329468848a105a1a1))
* **deps:** bump @nextcloud/router from ^3.1.0 to ^3.2.0 ([#13753](https://github.com/nextcloud/mail/issues/13753)) ([2735181](https://github.com/nextcloud/mail/commit/2735181917bb19b9d669038e15421837ef451b23))
* **deps:** bump dompurify from ^3.4.13 to ^3.4.14 ([1693f95](https://github.com/nextcloud/mail/commit/1693f95df0d8cc8cbe7488344a09bf6ba17f3374))
* **deps:** bump dompurify from ^3.4.14 to ^3.4.15 ([e6d19b8](https://github.com/nextcloud/mail/commit/e6d19b822fee1c10d16197bc7676181e637876ee))
* **deps:** bump dompurify from ^3.4.15 to v3.4.16 ([#13793](https://github.com/nextcloud/mail/issues/13793)) ([047e90c](https://github.com/nextcloud/mail/commit/047e90cf73921b0c9183985a3f293d4eda1cf1bd))
* **deps:** bump dompurify from ^3.4.15 to v3.4.17 ([7760aa2](https://github.com/nextcloud/mail/commit/7760aa2494ae9b232965935ceabb2f9a0d0d6f32))
* **deps:** bump ezyang/htmlpurifier from 4.19.0 to v4.19.1 ([#13742](https://github.com/nextcloud/mail/issues/13742)) ([5c25435](https://github.com/nextcloud/mail/commit/5c2543551d6c9aa2d991441b93a25e144b75c5c0))
* **deps:** bump html-to-text from ^10.0.0 to ^10.0.1 ([#13618](https://github.com/nextcloud/mail/issues/13618)) ([4db77bb](https://github.com/nextcloud/mail/commit/4db77bb897b594dfd9e05921c5f1ca261ba92cfc))
* **deps:** bump js-base64 from ^3.9.3 to ^3.9.4 ([#13743](https://github.com/nextcloud/mail/issues/13743)) ([27228c0](https://github.com/nextcloud/mail/commit/27228c0bae66604bd8a993bebfe4b7e9fe879eb1))
* **deps:** bump nextcloud/openapi-extractor from ^1.8.7 to ^1.9.1 ([#13755](https://github.com/nextcloud/mail/issues/13755)) ([0c7cd36](https://github.com/nextcloud/mail/commit/0c7cd36d435c75003b0527dbfca6b176931b71ea))
* **deps:** bump p-limit from ^7.3.1 to ^7.3.3 ([a88f739](https://github.com/nextcloud/mail/commit/a88f739cca42edfbba3577da40091f6ad16643e6))
* **deps:** bump rubix/ml from 2.5.5 to v2.6.0 ([#13756](https://github.com/nextcloud/mail/issues/13756)) ([7c50328](https://github.com/nextcloud/mail/commit/7c503282f24ee425febcfe088331108581a2d252))
* **deps:** bump sabberworm/php-css-parser from ^9.4.0 to ^9.5.0 ([#13757](https://github.com/nextcloud/mail/issues/13757)) ([13ba238](https://github.com/nextcloud/mail/commit/13ba238420c20d9bb0bac6ee77bc0c4fc43f5b07))
* **deps:** bump sebastiankrupinski/jmap-client-php from ^2.0.0 to ^2.1.0 ([#13758](https://github.com/nextcloud/mail/issues/13758)) ([e573dfb](https://github.com/nextcloud/mail/commit/e573dfb628404a3bbfd2996ad8c60dde026e4528))
* **deps:** bump stylelint from ^17.14.1 to ^17.15.0 ([#13759](https://github.com/nextcloud/mail/issues/13759)) ([dcde740](https://github.com/nextcloud/mail/commit/dcde7404a9f20e41a7ba4679c61b8181bf305c01))
* **deps:** bump webdav from 5.10.0 to v5.11.0 ([#13760](https://github.com/nextcloud/mail/issues/13760)) ([2f562a4](https://github.com/nextcloud/mail/commit/2f562a4f713387968feef7e388ef9fb9059d1e4d))
* **deps:** Fix npm audit ([636dbf4](https://github.com/nextcloud/mail/commit/636dbf46c1449ea2fc8aa8ba3408d63d367ebe7b))
* **deps:** Fix npm audit ([60fae77](https://github.com/nextcloud/mail/commit/60fae77b05f00041b96eb96355938ff0de232234))
* **deps:** Fix npm audit ([40a9f44](https://github.com/nextcloud/mail/commit/40a9f444b05589c937ea291748e3b0860df65a1c))
* detect octet-stream ICS attachments ([f4374d8](https://github.com/nextcloud/mail/commit/f4374d8ebc1204381212ac790a71f58e8dcea52d))
* **dns:** Update public suffix list ([b1a8f37](https://github.com/nextcloud/mail/commit/b1a8f378eba88a69c10b30289168082b40be2ce3))
* **dns:** Update public suffix list ([bed3a67](https://github.com/nextcloud/mail/commit/bed3a67ce00c4a3a206e9ba974630d91d073d483))
* **dns:** Update public suffix list ([6b9ecac](https://github.com/nextcloud/mail/commit/6b9ecac3ee8fb31f410319cdb931f412c5372dee))
* **drafts:** keep attachments when saving drafts to IMAP ([cfbbd2a](https://github.com/nextcloud/mail/commit/cfbbd2a20d6ecefd249f0f317c3d5d4300671dfc))
* **filters:** require at least one condition per mail filter ([93a7cda](https://github.com/nextcloud/mail/commit/93a7cdad2928ee53f676b58855b91e746c9a72a3))
* floating editor wide size ([1986d2c](https://github.com/nextcloud/mail/commit/1986d2cda3f11fe5f931cc2cb6bd20133e06219a))
* handling attachment when it is the only part of the message ([5bfc21d](https://github.com/nextcloud/mail/commit/5bfc21ddf381040a554d10363d0c6abc8848b21d))
* **i18n:** Use ellipsis instead of triple dots on UserMigration messages ([4023148](https://github.com/nextcloud/mail/commit/40231488f3c80f30ed43df39e7e5aa528c517644))
* **i18n:** Use positional placeholders for UserMigration and remove 'user' word ([7279577](https://github.com/nextcloud/mail/commit/7279577956c3eb9be27bd0e81ba9783a92a0c032))
* **imap:** declare UTF-8 charset for IMAP search queries ([8224e4c](https://github.com/nextcloud/mail/commit/8224e4c70badd288d5d70f0d1ef482d0a375850e))
* keep floating composer inside NcContent ([dd856d5](https://github.com/nextcloud/mail/commit/dd856d589d03585ba94f656d64582547cd687095))
* **l10n:** translate delete tag dialog title ([35d8924](https://github.com/nextcloud/mail/commit/35d89245cd67559cb4dd82924d39d9b6ce9fe285))
* **l10n:** Update translations from Transifex ([119f4e1](https://github.com/nextcloud/mail/commit/119f4e1cc16dca751a9e92636d314ddc0a812a01))
* **l10n:** Update translations from Transifex ([6686731](https://github.com/nextcloud/mail/commit/6686731217e7fc7f0856e6a455e26a4953d16c06))
* **l10n:** Update translations from Transifex ([e3d34ad](https://github.com/nextcloud/mail/commit/e3d34adaba21ac75bf4b3609a99985a76f491606))
* **l10n:** Update translations from Transifex ([3ab87af](https://github.com/nextcloud/mail/commit/3ab87afae19065a6b40425abe84beca8c54beb81))
* **l10n:** Update translations from Transifex ([5a22fd4](https://github.com/nextcloud/mail/commit/5a22fd486dbbf49cfe5412746986df8bac73ecea))
* **l10n:** Update translations from Transifex ([7f414d6](https://github.com/nextcloud/mail/commit/7f414d66f4bc1cbdfd4106d132150e3048086883))
* **l10n:** Update translations from Transifex ([6048899](https://github.com/nextcloud/mail/commit/60488990b6852c6832aa31c1edb7005fb84e24c5))
* **l10n:** Update translations from Transifex ([aa9d951](https://github.com/nextcloud/mail/commit/aa9d9512df5548b75c80aef6999515474ff7b996))
* **l10n:** Update translations from Transifex ([6c41f08](https://github.com/nextcloud/mail/commit/6c41f08b03878afc6ba6646b16b1a459cbc90732))
* **l10n:** Update translations from Transifex ([f5db6a6](https://github.com/nextcloud/mail/commit/f5db6a62924596c096fbb032dfa168aeff9d5dfc))
* **l10n:** Update translations from Transifex ([344b3b9](https://github.com/nextcloud/mail/commit/344b3b9a78406dbf85a55472af0ec8ae7c76d1e5))
* **l10n:** Update translations from Transifex ([553f63f](https://github.com/nextcloud/mail/commit/553f63f8a84a35a54fc1f84838976c92467ebd7f))
* **l10n:** Update translations from Transifex ([d344920](https://github.com/nextcloud/mail/commit/d3449203cd4a45557cfb7fefc1652a3778955c0b))
* **l10n:** Update translations from Transifex ([e600a4c](https://github.com/nextcloud/mail/commit/e600a4cfc08c531a19e3cc9f42eecdc05fbbbbf2))
* **l10n:** Update translations from Transifex ([aa76ad3](https://github.com/nextcloud/mail/commit/aa76ad3ba037a66815657ae9e95f508a856afdc9))
* **l10n:** Update translations from Transifex ([6b818d8](https://github.com/nextcloud/mail/commit/6b818d8d60442edf5729c41f9155f69d45a7a0a0))
* **l10n:** Update translations from Transifex ([dadbea8](https://github.com/nextcloud/mail/commit/dadbea81bfc25a9d7edf58b4681190389a7f56a6))
* **l10n:** Update translations from Transifex ([6dba81c](https://github.com/nextcloud/mail/commit/6dba81cd5b097cd5075ddb704f0521721c94e6d3))
* **l10n:** Update translations from Transifex ([df05e85](https://github.com/nextcloud/mail/commit/df05e850df282c45c62a1d8769a507cfd2ef4028))
* **l10n:** Update translations from Transifex ([4227c9c](https://github.com/nextcloud/mail/commit/4227c9c4e9c9b6ba20c84efd61972731528ee0aa))
* **l10n:** Update translations from Transifex ([5dc6587](https://github.com/nextcloud/mail/commit/5dc6587f6670bab5dc134dd8d801c35e2843f746))
* **l10n:** Update translations from Transifex ([cb380ea](https://github.com/nextcloud/mail/commit/cb380ea691998d6318666fde2c6d21c4096883f5))
* **l10n:** Update translations from Transifex ([55c25ff](https://github.com/nextcloud/mail/commit/55c25ff92f07d08fb3b4a20e09123a4ad666aa70))
* **l10n:** Update translations from Transifex ([a0cf1a1](https://github.com/nextcloud/mail/commit/a0cf1a1d845966055fcfe4a5491001b5d024ee71))
* **l10n:** Update translations from Transifex ([1e99309](https://github.com/nextcloud/mail/commit/1e9930996025580ac8fd157829887790a546fcc0))
* **l10n:** Update translations from Transifex ([18cd020](https://github.com/nextcloud/mail/commit/18cd02095256e8f20b0ab0f5b9f5b5c46ed06aec))
* **l10n:** Update translations from Transifex ([9be108c](https://github.com/nextcloud/mail/commit/9be108c16b7cf336fe655d2f1ac5face5a8d17b1))
* **l10n:** Update translations from Transifex ([9c5dd6a](https://github.com/nextcloud/mail/commit/9c5dd6ae6c18e79ca095f078dfa006a6593f2354))
* **l10n:** Update translations from Transifex ([4c78169](https://github.com/nextcloud/mail/commit/4c781698da44baa38f30b1319f62f8b6de7fc042))
* **l10n:** Update translations from Transifex ([71de457](https://github.com/nextcloud/mail/commit/71de457cbf8aa54aeefb1aa681060e016d564fc8))
* **l10n:** Update translations from Transifex ([6ef09d7](https://github.com/nextcloud/mail/commit/6ef09d7c06c6ade5c234f54e20999bfe6dc53b62))
* **l10n:** Update translations from Transifex ([86e684e](https://github.com/nextcloud/mail/commit/86e684e006e9771d57dccbb41e633ffcc7f85ed9))
* **l10n:** Update translations from Transifex ([833ef69](https://github.com/nextcloud/mail/commit/833ef69f9184088ac1eeefae7aa70a9233848c89))
* **l10n:** Update translations from Transifex ([62a2571](https://github.com/nextcloud/mail/commit/62a2571d55c5441d460eed56ffa3c9c8e809c31c))
* **l10n:** Update translations from Transifex ([31ccccd](https://github.com/nextcloud/mail/commit/31ccccd380ebf8821d46c4e0e4d5b2b13710a150))
* **l10n:** Update translations from Transifex ([8b816cb](https://github.com/nextcloud/mail/commit/8b816cb25cb9252a2264f5433a2dda69064954f1))
* **l10n:** Update translations from Transifex ([4025005](https://github.com/nextcloud/mail/commit/4025005290a9dd36312b560513fd721d75d6c74f))
* **l10n:** Update translations from Transifex ([346c617](https://github.com/nextcloud/mail/commit/346c617d8fc49b9102cc3014c0912ff43870d9c4))
* **l10n:** Update translations from Transifex ([464b54f](https://github.com/nextcloud/mail/commit/464b54fcce3a860b064780d678a3f35ec905be90))
* **l10n:** Update translations from Transifex ([559727a](https://github.com/nextcloud/mail/commit/559727a2e2daf94fbfdfb8487a883caec0b439a7))
* **l10n:** Update translations from Transifex ([fb288da](https://github.com/nextcloud/mail/commit/fb288da4a44535618222947f0bdb7bf3f586044f))
* **l10n:** Update translations from Transifex ([1b6bba9](https://github.com/nextcloud/mail/commit/1b6bba92e76ce47e0a5bd8aa91c3db3a0bc2d261))
* **l10n:** Update translations from Transifex ([f3efb60](https://github.com/nextcloud/mail/commit/f3efb60e770a9b07a1a07d45264ae40084b87799))
* **l10n:** Update translations from Transifex ([f016a24](https://github.com/nextcloud/mail/commit/f016a24ecea987b3405a1581262444654acc2365))
* **l10n:** Update translations from Transifex ([f046085](https://github.com/nextcloud/mail/commit/f0460858291c984aa6defa9c7532ef3f1ce900db))
* **l10n:** Update translations from Transifex ([c186cc5](https://github.com/nextcloud/mail/commit/c186cc547a640d3cefb193c271f76de07652ffee))
* **l10n:** Update translations from Transifex ([512fa74](https://github.com/nextcloud/mail/commit/512fa74f3e0806ee505571feb6050f5c97134318))
* **l10n:** Update translations from Transifex ([8c35d16](https://github.com/nextcloud/mail/commit/8c35d16a29634b23d0ecfac41b8f4f18432235e9))
* **l10n:** Update translations from Transifex ([6a2e4e1](https://github.com/nextcloud/mail/commit/6a2e4e1b80ad5d17b5d90160f34620a87107d141))
* **l10n:** Update translations from Transifex ([d39f9d0](https://github.com/nextcloud/mail/commit/d39f9d0841a45b8c02a59dd6faef48d8cd0dfd7a))
* **l10n:** Update translations from Transifex ([a01c645](https://github.com/nextcloud/mail/commit/a01c6459055b3b29c1cf7e09625e669c0b954d16))
* **l10n:** Update translations from Transifex ([2913756](https://github.com/nextcloud/mail/commit/291375649dd5c1ec5071876cfa842ca16a2802b5))
* **oauth:** store the rotated Microsoft refresh token ([a62af9b](https://github.com/nextcloud/mail/commit/a62af9b796e617d14a15b7aa807c5c7dbc68e55b))
* **provisioning:** Flag port as faulty instead of host ([2ccb2f8](https://github.com/nextcloud/mail/commit/2ccb2f823af3d4e8098f9efbb9e44ce884e6c835))
* **provisioning:** show TLS modes and master user in occ list output ([890a88c](https://github.com/nextcloud/mail/commit/890a88c0c585e0254bf04d19ec43904bc60a3fc5))
* refetching full account configuration of update ([ecb1532](https://github.com/nextcloud/mail/commit/ecb15328d01c9f0c3300659cdd10decf8888cc46))
* Remove iframe resizer workaround to calculate height ([0b68e2d](https://github.com/nextcloud/mail/commit/0b68e2d0b832ebbc10f752a676946ec01abd8c17))
* Remove legacy method calls from tests/bootstrap.php ([1591151](https://github.com/nextcloud/mail/commit/1591151cdac9974e0f244acb9c3d1d8521a646ff))
* Reset array after filtering ([dc76efc](https://github.com/nextcloud/mail/commit/dc76efc9037530cb55677a18a74fea5510086a4b))
* **settings:** key the account settings sections ([7266637](https://github.com/nextcloud/mail/commit/726663773657882a2f63d8d3ecf8dfe0d13d4d6f))
* shareapi config key name ([8d9307f](https://github.com/nextcloud/mail/commit/8d9307f56cb1563a0d0fdd053e21d577b6a526a4))
* **smime:** use the first value of repeated subject fields ([333c165](https://github.com/nextcloud/mail/commit/333c165978819f1f540175c4b6af58088051342c))
* **sync:** apply the search filter as a restriction ([86a2b44](https://github.com/nextcloud/mail/commit/86a2b44b8fff3a72c990c68655cb50308070f0ba))
* **ui:** load more messages without scrolling ([1e5f733](https://github.com/nextcloud/mail/commit/1e5f733a2a1a7a4f461f61bb2d96aa70403206d4))
* **ui:** remove redundant envelope fetch on mailbox switch ([ac48ea7](https://github.com/nextcloud/mail/commit/ac48ea7db56bcb7d7847b575928474268a33486f))
* use envelope databaseId instead of thread route id when saving attachments ([048f607](https://github.com/nextcloud/mail/commit/048f6077f54afc14417d6f9ef73513eae41db9d3))
* use pdf viewer instead of office ([78d2935](https://github.com/nextcloud/mail/commit/78d293514287561b95fc0b92676ef75cfdb2c2a1))
* **UserMigration:** Validate imported data like the forms do ([a425dc8](https://github.com/nextcloud/mail/commit/a425dc8bb256aa9ea150e5282a6d1360e5f60cfe))


### Features

* **composer:** align inline images ([0d848de](https://github.com/nextcloud/mail/commit/0d848de3accae10b5465ad935512f726772162eb))
* **provisioning:** Add support for Dovecot master user authentication ([2ea9c81](https://github.com/nextcloud/mail/commit/2ea9c81918df6415a96dcd00fdf2b4583c450455))
* **settings:** always show the filters section ([ef431af](https://github.com/nextcloud/mail/commit/ef431af1b6b7640771b94143f3a9b449d2433491))
* **sieve:** Add redirect action ([9d01bd0](https://github.com/nextcloud/mail/commit/9d01bd01c77822615785f1634b3b984d188ae6ee))
* **UserMigration:** Overwork migration to include all settings ([4529f50](https://github.com/nextcloud/mail/commit/4529f50fc2081ac9b4af7505ebf76619b8e28c04))
* **vue3:** drop the unused v-tooltip plugin ([741c44a](https://github.com/nextcloud/mail/commit/741c44a02aeed9dc7fc3b6398af9bedb4f31beff))
* **vue3:** import emoji helpers from their subpath ([a6a6b86](https://github.com/nextcloud/mail/commit/a6a6b8648ab76f6f2ec305e78b3a11c72e6aee09))
* **vue3:** remove the unused vue-autosize directive ([223f2f9](https://github.com/nextcloud/mail/commit/223f2f96b54325cdb706a7e2f38feba8468d0e84))
* **vue3:** replace vue-tabs-component with NcRadioGroup ([aa1a500](https://github.com/nextcloud/mail/commit/aa1a500ffb0de6a17a755d634e19965791b773cd))
* **vue3:** replace vue-treeselect with NcSelect ([abe8119](https://github.com/nextcloud/mail/commit/abe81198dbee93cc1939b29bfec4dc92920525d7))
* **vue3:** swap the FilePicker component for the builder ([f7fa0af](https://github.com/nextcloud/mail/commit/f7fa0af95f49a8ac1201b44c3bad0e91d852d720))
* **vue3:** swap the isMobile mixin for useIsMobile ([065fe2e](https://github.com/nextcloud/mail/commit/065fe2e912aaf925e8b423670e429eba82e223cb))


### Performance Improvements

* **db:** index the iMIP invitation scan ([#13623](https://github.com/nextcloud/mail/issues/13623)) ([f16ebc1](https://github.com/nextcloud/mail/commit/f16ebc1eca66fdcec7906c33fc8416232f6918ff)), closes [#2](https://github.com/nextcloud/mail/issues/2)
* **db:** load local-message children via PK join ([e084d92](https://github.com/nextcloud/mail/commit/e084d928e50d2bca79dbc4eb3c2ca9ec0522deaa))
* **db:** use subqueries for recipient and tag search ([5816013](https://github.com/nextcloud/mail/commit/5816013e753698ab7db8b8f2135d2ca9c3adadc7))
* **messages:** cut redundant work when opening a message ([1f8f582](https://github.com/nextcloud/mail/commit/1f8f5822ff3c90e4e5c4bc67b388debe6652ccea))



# [5.12.0-rc.1](https://github.com/nextcloud/mail/compare/v5.12.0-beta.2...v5.12.0-rc.1) (2026-09-03)


### Bug Fixes

* avatar size on hover ([7bfe6ca](https://github.com/nextcloud/mail/commit/7bfe6ca74dc9cd6d6841ab7cfd3b801e8adb22cd))
* **delegation:** check if delegated user has access to destination mailbox ([5b97069](https://github.com/nextcloud/mail/commit/5b97069fefdea9cb7fdb7c10348a683287fb14e0))
* **dns:** Update public suffix list ([17d604d](https://github.com/nextcloud/mail/commit/17d604d4a5af0fcea815a06bf20f8b1b949c67f9))
* **imap:** handle korean Windows encoding ks_c_5601-1987/ks_c_5601-1989 ([5131dac](https://github.com/nextcloud/mail/commit/5131dac54956d6e0959ac3070b174133eafe343c))
* **l10n:** Update translations from Transifex ([4f0c569](https://github.com/nextcloud/mail/commit/4f0c5697f3523d7f47899b52bd011c71fdec4c32))
* **l10n:** Update translations from Transifex ([801e811](https://github.com/nextcloud/mail/commit/801e8116fa304af17010fa572135de24fe2ee58e))
* **sieve:** terminate installed scripts with CRLF ([80ff3ce](https://github.com/nextcloud/mail/commit/80ff3ce715cdf3e52c71a4083fc75c3c426548af))


### Features

* ability to disable sync job by configuration ([3788f4d](https://github.com/nextcloud/mail/commit/3788f4d4d7d03936f6a7cd9354b2a5f7599321d4))


### Performance Improvements

* **db:** index the mailbox list sort ([d86b644](https://github.com/nextcloud/mail/commit/d86b644b8d2f8e225a4fb65ba489c76bbd0f0587))
* **internal-address:** prefix userId in the idx ([f4b88ab](https://github.com/nextcloud/mail/commit/f4b88ab99bdbec9f3645e3aeaab5763668160932))



# [5.12.0-beta.2](https://github.com/nextcloud/mail/compare/v5.12.0-beta.1...v5.12.0-beta.2) (2026-08-31)


### Bug Fixes

* **composer:** remove duplicate Cc/Bcc button ([1723209](https://github.com/nextcloud/mail/commit/1723209e396d7f1608ced1a2b209719cfc6b5962))
* **deps:** bump @nextcloud/cdav-library from ^2.6.2 to ^2.7.0 ([#13562](https://github.com/nextcloud/mail/issues/13562)) ([477b331](https://github.com/nextcloud/mail/commit/477b33192f53e47be5e85e865f7c29dd29354861))
* **deps:** bump @nextcloud/vue from ^8.40.0 to ^8.41.0 ([1d4c42f](https://github.com/nextcloud/mail/commit/1d4c42fc8de81b8312e21f60dd723229a4732c06))
* **deps:** bump core-js from ^3.49.0 to ^3.50.0 ([#13563](https://github.com/nextcloud/mail/issues/13563)) ([695c1cd](https://github.com/nextcloud/mail/commit/695c1cdc0cddeaa2032f414b9ebc3c25aceb27d8))
* **deps:** bump js-base64 from ^3.8.0 to ^3.9.3 ([#13564](https://github.com/nextcloud/mail/issues/13564)) ([51a6df8](https://github.com/nextcloud/mail/commit/51a6df865e4293fbccaa71668172f6b0b3531dda))
* **deps:** bump rubix/ml from 2.5.4 to v2.5.5 ([#13573](https://github.com/nextcloud/mail/issues/13573)) ([23670fb](https://github.com/nextcloud/mail/commit/23670fba39fcc9fe7af26f8177fcaa3885cbf6e9))
* **deps:** bump uuid from ^14.0.1 to ^14.0.2 ([#13575](https://github.com/nextcloud/mail/issues/13575)) ([f691568](https://github.com/nextcloud/mail/commit/f691568c6131c7241451a8be70334285400196f8))
* draft reset when click outside ([30de189](https://github.com/nextcloud/mail/commit/30de1894127ea2269b8e7e7880a886b6cb0463f6))
* **l10n:** Update translations from Transifex ([38ea343](https://github.com/nextcloud/mail/commit/38ea343f3d4ac96c810d070af381b8d05b3404ab))
* **l10n:** Update translations from Transifex ([652c64f](https://github.com/nextcloud/mail/commit/652c64fc8f9f43f166380bf5b61de2bb5c15b7b1))
* **l10n:** Update translations from Transifex ([098b0c4](https://github.com/nextcloud/mail/commit/098b0c46b009f17a7bcbe782a2f74869532c9665))
* **l10n:** Update translations from Transifex ([081489c](https://github.com/nextcloud/mail/commit/081489cd9fb622364d7e85188ef1627a92cf39b6))
* **l10n:** Update translations from Transifex ([12d4b0d](https://github.com/nextcloud/mail/commit/12d4b0daa422ed8268119687b044fd27e6504858))
* **l10n:** Update translations from Transifex ([d6c81b8](https://github.com/nextcloud/mail/commit/d6c81b81dea6701fa6b6039b6981b86f6b6e8949))
* mail printing with hidden images ([bbefc5f](https://github.com/nextcloud/mail/commit/bbefc5ff3508ed4b77f0fb4dd77fa6aee03d304d))
* **translateText:** add termination condition ([a5e384a](https://github.com/nextcloud/mail/commit/a5e384a59e4bcb1d006940016b58080481c0a816))


### Features

* **deps:** add Nextcloud 36 support ([a758dd7](https://github.com/nextcloud/mail/commit/a758dd7f171f854b9ee735f4d62e9fadec147230))
* **provisioning:** Add possibility to use LDAP attributes within provisioning templates ([a8312c6](https://github.com/nextcloud/mail/commit/a8312c6600045e812c603c29403026cc0e471111))



# [5.12.0-beta.1](https://github.com/nextcloud/mail/compare/v5.11.0-beta.3...v5.12.0-beta.1) (2026-08-25)


### Bug Fixes

* actions for special folders ([#13498](https://github.com/nextcloud/mail/issues/13498)) ([10d335e](https://github.com/nextcloud/mail/commit/10d335e86a735851fc4c484f85a0dbd6f9fe345b)), closes [#9106](https://github.com/nextcloud/mail/issues/9106)
* add sandbox for iframe ([90a74e4](https://github.com/nextcloud/mail/commit/90a74e45d1dd16fec953f5dbe48c598dc1177ea1))
* allow scripts in message iframe sandbox so the body resizes ([34935aa](https://github.com/nextcloud/mail/commit/34935aa945cdef543e41bcf8d8810adfa08a6c1c)), closes [#13088](https://github.com/nextcloud/mail/issues/13088) [#13527](https://github.com/nextcloud/mail/issues/13527)
* **attachments:** don't preview attachments when viewer app is disabled ([5cd0b5e](https://github.com/nextcloud/mail/commit/5cd0b5e94eb000c198e58f44fc90b5fa2e616c69))
* buttons alignment and minor graphic fixes in signature editor ([e1f76c6](https://github.com/nextcloud/mail/commit/e1f76c62cd2cf5332354d20351dbd641922d0820))
* checking permissions while selecting folder for quick action ([1faee39](https://github.com/nextcloud/mail/commit/1faee3910438975383e37b026dd501d495094948))
* **composer:** keep resized image dimensions in sent messages ([c6ea817](https://github.com/nextcloud/mail/commit/c6ea817ea7b843507c14020f04970d01901b85ed))
* **composer:** only warn about missing 'To' when cc/bcc are set ([6e414b2](https://github.com/nextcloud/mail/commit/6e414b213463f48fd838db524604f3f6029efe23))
* **dav:** use the default webdav client instead of patching axios ([3d24f04](https://github.com/nextcloud/mail/commit/3d24f04c8aec6fb4abb17b538898009dfdae100a))
* **deps:** bump @nextcloud/vue from ^8.39.0 to ^8.40.0 ([2408eeb](https://github.com/nextcloud/mail/commit/2408eeb5f7903b472a9f82b0d806d80b61a4b388))
* **deps:** bump dompurify from ^3.4.11 to ^3.4.13 ([#13550](https://github.com/nextcloud/mail/issues/13550)) ([1f48475](https://github.com/nextcloud/mail/commit/1f48475246ae4ae757cb0434e84134041084b1af))
* **deps:** bump dompurify from ^3.4.11 to v3.4.13 ([7a16787](https://github.com/nextcloud/mail/commit/7a16787f281665a0b993559b515b98f51345a0da))
* **deps:** bump p-limit from ^7.3.0 to ^7.3.1 ([#13551](https://github.com/nextcloud/mail/issues/13551)) ([603cf91](https://github.com/nextcloud/mail/commit/603cf916383106f9d4f1daa0afed7f07f8b76e27))
* **deps:** bump rubix/ml from 2.5.3 to v2.5.4 ([#13552](https://github.com/nextcloud/mail/issues/13552)) ([5b71bbb](https://github.com/nextcloud/mail/commit/5b71bbb2765f7d0f213bb219725e0dc9056a094c))
* **deps:** bump stylelint from ^17.14.0 to ^17.14.1 ([#13553](https://github.com/nextcloud/mail/issues/13553)) ([826b024](https://github.com/nextcloud/mail/commit/826b0241468ae3eed77e13147fd598d10e57ba23))
* **deps:** Fix npm audit ([3b9ba00](https://github.com/nextcloud/mail/commit/3b9ba000bd58bd2ed7bf22e0be53d4cbccf1bcde))
* enabling html ids inside email body to permit css targetting ([3a0ce99](https://github.com/nextcloud/mail/commit/3a0ce99001b524b161a9126cd4fb07fe8d0c0c56))
* **imap:** skip fetch results without a UID during sync ([6f9b14a](https://github.com/nextcloud/mail/commit/6f9b14af9a92a1f0f45eee780f9e5aa5fb8e3d3f))
* **l10n:** Update translations from Transifex ([6ea9f42](https://github.com/nextcloud/mail/commit/6ea9f425ff4b1488431844ea5bd7e03b4b882520))
* **l10n:** Update translations from Transifex ([c28e050](https://github.com/nextcloud/mail/commit/c28e0508bef04f70aa7cff07ca93694b747aafd8))
* **l10n:** Update translations from Transifex ([c685cdf](https://github.com/nextcloud/mail/commit/c685cdf03b80e3e9502d54d0a7599f404bae096e))
* **l10n:** Update translations from Transifex ([e5734fe](https://github.com/nextcloud/mail/commit/e5734fe250eba06776802c80bb0e52f3cb625673))
* **l10n:** Update translations from Transifex ([c5a4760](https://github.com/nextcloud/mail/commit/c5a47603a5717403c5deab55dd7a1c980b773666))
* **l10n:** Update translations from Transifex ([0a46907](https://github.com/nextcloud/mail/commit/0a469072c438fce4692b06e386e38aa77b3fe0ad))
* **l10n:** Update translations from Transifex ([f3323dc](https://github.com/nextcloud/mail/commit/f3323dc8c8627a3a2f10a271ebf5523ef79703c5))
* **l10n:** Update translations from Transifex ([7e34b55](https://github.com/nextcloud/mail/commit/7e34b552e8b221265dd557e97fbeaaa41decb8ed))
* **l10n:** Update translations from Transifex ([3a7fb11](https://github.com/nextcloud/mail/commit/3a7fb110805364e2384419a7457a1a4c5f6ff934))
* **l10n:** Update translations from Transifex ([c7cf4fb](https://github.com/nextcloud/mail/commit/c7cf4fba28f550c9b0d72745085fae41f96629ae))
* **l10n:** Update translations from Transifex ([7ffc781](https://github.com/nextcloud/mail/commit/7ffc7816fc013eec7b9e99888f04da79680ecc4f))
* **l10n:** Update translations from Transifex ([0261197](https://github.com/nextcloud/mail/commit/0261197a48ae0f2e3d8c6026db03eb59df983e4e))
* **l10n:** Update translations from Transifex ([d77e439](https://github.com/nextcloud/mail/commit/d77e4399aeeb0f51c11d2e9f230f58c8b0da0bad))
* **l10n:** Update translations from Transifex ([c385780](https://github.com/nextcloud/mail/commit/c3857804dce92fe05542cf57d23407d25eddf7c0))
* **l10n:** Update translations from Transifex ([1968041](https://github.com/nextcloud/mail/commit/1968041ebcbd120bfce97be65d40fe636428252b))
* **migration:** heal legacy non-bool appconfig values ([f4d0c12](https://github.com/nextcloud/mail/commit/f4d0c12af58acb85dac4bdc2839142ee434e3f45))
* **migration:** support the new OCP DB schema API ([b5283cf](https://github.com/nextcloud/mail/commit/b5283cf1be092b55a4112e008b3e30c46b9669d4))
* minor adjustment in moving messages, threads and folders ([4b7d231](https://github.com/nextcloud/mail/commit/4b7d2311886f41fbd44413e0e406ca970d2c4309))
* **navigation:** show the unified inbox icon ([5b76052](https://github.com/nextcloud/mail/commit/5b76052296a7b53543dd9c93bad2f59af5d0390b))
* **proxy:** preserve percent-encoded image URLs in proxy link ([6ee86ed](https://github.com/nextcloud/mail/commit/6ee86ed1cd2b90a09c2736c29f6c44eeca2be085))
* **psalm:** resolve type issues ahead of the Psalm 6 upgrade ([ca95cb3](https://github.com/nextcloud/mail/commit/ca95cb3d554342d8f9dcfbe7cd828a711693f0f7)), closes [#11224](https://github.com/nextcloud/mail/issues/11224)
* **settings:** mount account-settings dialog at app root ([6c9dc30](https://github.com/nextcloud/mail/commit/6c9dc306127fe25f31945b4b2033dc7127371399))
* **signature:** insert "-- " separator for plain text only ([6ffd898](https://github.com/nextcloud/mail/commit/6ffd898e77305b99cfa75017ded9fb6805ed12bf)), closes [#3457](https://github.com/nextcloud/mail/issues/3457)
* the hint that theres no to reciepient ([bb3e1e1](https://github.com/nextcloud/mail/commit/bb3e1e1aad71a352c9a281a96a946d68b523babb))
* **translation:** detect message language in the browser ([d465e6b](https://github.com/nextcloud/mail/commit/d465e6b206eb1e57f444ae8138753f6addaf05eb))
* **TranslationModal:** language code detection ([c7a993b](https://github.com/nextcloud/mail/commit/c7a993bb0bf0be691f5055a1e14b5a33c92761c5))
* **ui:** restore virtual start mailbox too ([7bb70d1](https://github.com/nextcloud/mail/commit/7bb70d1cdec02cccfb44bbf2f7e8008790cde430))


### Features

* add hint that content is ai generated ([45f2e2c](https://github.com/nextcloud/mail/commit/45f2e2c70c8b34072c80800418a2a3fac28c2872))
* **composer:** insert images from Files ([feb8e15](https://github.com/nextcloud/mail/commit/feb8e158d4ab37afac4cce9fb4708619b377e0dd))
* **composer:** reflect the selection in the image picker button ([f82a541](https://github.com/nextcloud/mail/commit/f82a541aab70b154b74b15eee299d5d456112284))
* do not autoreply to noreply@ and no-reply@ senders ([09ef38e](https://github.com/nextcloud/mail/commit/09ef38e503905137cf4600ddab9ae5a60a55c8e4))
* floating composer editor ([e45f36c](https://github.com/nextcloud/mail/commit/e45f36c572b3fcba7ad09a4ec260205dd18b6dee))
* warn users when sending email with empty to field ([71c316e](https://github.com/nextcloud/mail/commit/71c316e21ba287c76157825beb15b87d1db95d32))



# [5.11.0-beta.3](https://github.com/nextcloud/mail/compare/v5.11.0-beta.2...v5.11.0-beta.3) (2026-08-10)


### Bug Fixes

* force user identifier when saving tags ([383ed96](https://github.com/nextcloud/mail/commit/383ed96cfa719d8c2ba3c6dbe508435c97dcb8d5))
* handle empty replyTo array properly ([c6dfd90](https://github.com/nextcloud/mail/commit/c6dfd909901b4fe265d0732599e78add9bac9273))
* **l10n:** Update translations from Transifex ([6aa70c5](https://github.com/nextcloud/mail/commit/6aa70c5ab8c826a7bff12997f0839576928bdf20))
* **l10n:** Update translations from Transifex ([f0df881](https://github.com/nextcloud/mail/commit/f0df881b13e4d39832ff9fca03dafa10f1e3d89d))
* **l10n:** Update translations from Transifex ([ee29ae6](https://github.com/nextcloud/mail/commit/ee29ae615d99099c5401e73cb753dc2967a210ee))
* Rename messageId to uid ([9fb470f](https://github.com/nextcloud/mail/commit/9fb470f53a09bcb95eb3e1d3bcbedc4f4f712cd6))


### Features

* make some events webhook compatible ([759ea03](https://github.com/nextcloud/mail/commit/759ea030153f9e6dd7391c66fe0478aeb21d8824))
* passing full reference to mailbox in BeforeMessageDeletedEvent ([7bbf139](https://github.com/nextcloud/mail/commit/7bbf139b83e06b0188389624f5afc405523d6f2f))
* text blocks empty state ([b8dd79c](https://github.com/nextcloud/mail/commit/b8dd79c7e333a3d66cdb24317f0d242de55c345b))



# [5.11.0-beta.2](https://github.com/nextcloud/mail/compare/v5.11.0-beta.1...v5.11.0-beta.2) (2026-08-06)


### Bug Fixes

* Adjust relative date display to also use timestamp for yesterday ([0f7dc0d](https://github.com/nextcloud/mail/commit/0f7dc0d9b70ba5f3285716c1da8e93e684ca3896))
* **ai-integrations:** check for star/end email in message bodies and validate json output for smart replies ([bdc1c1c](https://github.com/nextcloud/mail/commit/bdc1c1cbb05ee4c915d97bc5353045c05f4e6238))
* **composer:** keep signature images by switching to rich text ([e1ab04d](https://github.com/nextcloud/mail/commit/e1ab04dcdbd2f7b556c6f299715f7f5321b55e06))
* configurable timeout for connectivity tester ([18217d0](https://github.com/nextcloud/mail/commit/18217d06de2bb0b80e4cbd2c76b067feea45b677))
* Correct hasLocks() expiry check ([e5cfdaa](https://github.com/nextcloud/mail/commit/e5cfdaa1c38363fa3afc6cd012c82baa663becbf))
* correct spelling errors in error messages and comments ([7e774ef](https://github.com/nextcloud/mail/commit/7e774ef3cafcf8589f411e180740ec7192defe83))
* **deps:** bump postcss from ^8.5.16 to v8.5.18 ([#13365](https://github.com/nextcloud/mail/issues/13365)) ([e0a8523](https://github.com/nextcloud/mail/commit/e0a852320698ceefcaa447a7017c5c2186103dcd))
* **deps:** bump postcss from ^8.5.16 to v8.5.23 ([#13419](https://github.com/nextcloud/mail/issues/13419)) ([ef2bf1c](https://github.com/nextcloud/mail/commit/ef2bf1c3e26bbf51edb4c8b133ea54d38c81a9ae))
* **dns:** Update public suffix list ([eb88857](https://github.com/nextcloud/mail/commit/eb88857a98c164361209ddb3dfb1f48d8b6ed37d))
* **html:** prevent invalid UTF-8 from blanking mail body ([05b3289](https://github.com/nextcloud/mail/commit/05b3289cb0c20f011ea5cd515079d50acb599693))
* **html:** strip conditional markup from html mail bodies ([f90b646](https://github.com/nextcloud/mail/commit/f90b646d627a7dc36df6de18fc6bd5f9254b701a))
* **imap:** use PEEK when fetching attachment/body content ([b4463ef](https://github.com/nextcloud/mail/commit/b4463ef02b11f8fda9158d77772cd80b28a28c32))
* **imip:** log why an iMIP message was flagged as failed ([8121dd4](https://github.com/nextcloud/mail/commit/8121dd498f1e3afa714ab21465f152d5ec7c4e70))
* **l10n:** Update translations from Transifex ([b65261f](https://github.com/nextcloud/mail/commit/b65261f4d641c902316aff07c75266b2aa7d37ff))
* **l10n:** Update translations from Transifex ([54fc382](https://github.com/nextcloud/mail/commit/54fc382fd25634d9dfa3cdf5f5394dffbb44a42d))
* **l10n:** Update translations from Transifex ([3e6d415](https://github.com/nextcloud/mail/commit/3e6d415172bb3bb7abef1d9784d2cf41c1ae8f74))
* **l10n:** Update translations from Transifex ([d1cc084](https://github.com/nextcloud/mail/commit/d1cc084e2f3dbb46468dced01009063e4f77fe25))
* **l10n:** Update translations from Transifex ([3d29118](https://github.com/nextcloud/mail/commit/3d291183730fc1deef02f6f80041e69cad8a8a92))
* **l10n:** Update translations from Transifex ([ce89d03](https://github.com/nextcloud/mail/commit/ce89d03e87da330afa6ee01552cd7a7486713bb9))
* **l10n:** Update translations from Transifex ([a064b99](https://github.com/nextcloud/mail/commit/a064b99606eaf83f73cda6afb4ba3268c177e49c))
* **l10n:** Update translations from Transifex ([cd5c729](https://github.com/nextcloud/mail/commit/cd5c72999d00067c58c1e3e3659e4b1f764f999d))
* **l10n:** Update translations from Transifex ([61e5828](https://github.com/nextcloud/mail/commit/61e5828a5af95ba1a2109d750bc0bf5d02e6b702))
* **l10n:** Update translations from Transifex ([452e9c1](https://github.com/nextcloud/mail/commit/452e9c1de6e98097263eee3a16b4c2e77b38673c))
* **l10n:** Update translations from Transifex ([88dbf02](https://github.com/nextcloud/mail/commit/88dbf027343a8abefa50de8efcc01c110e5e67c6))
* **mailbox:** Flag shared mailboxes as shared ([2c71bdc](https://github.com/nextcloud/mail/commit/2c71bdcd6486eca2213964fc3896fc2595b35b32))
* **mailbox:** Ignore prefix-less namespaces in shared detection ([e9061ca](https://github.com/nextcloud/mail/commit/e9061cad97e66a0804a4fb60334f964a6e2d9fc8))
* **search:** use deep link ([7456e21](https://github.com/nextcloud/mail/commit/7456e21a946212ea4aee630a52ccc42e9ecfce57))
* **settings:** Add loading states ([94c5159](https://github.com/nextcloud/mail/commit/94c51599fb00f778c47e0d8fa610ad2c10967560))
* **settings:** bind signature editor to the account writing mode ([89f8bf0](https://github.com/nextcloud/mail/commit/89f8bf0a63085bea08ab8e749797e647bf84edd8))
* **UI:** 2 columns for filtering checkboxes instead of 3 (better readability) ([46657fd](https://github.com/nextcloud/mail/commit/46657fd6e3521f0bc320e8a86bdabd561755d172))
* unify mail printing ([d141a57](https://github.com/nextcloud/mail/commit/d141a5740d92a18ac1d66a3df121c2697f1c0a41))


### Features

* filtering folders in mailbox picker ([54fdfab](https://github.com/nextcloud/mail/commit/54fdfab8a2504f28c833a48d03d69b796735c9aa))
* sync imap and smtp credentials while filling new account form ([08bad9d](https://github.com/nextcloud/mail/commit/08bad9d127ce6134670a6a2fc59d20ceb7f2fbae))
* **ui:** Add options for auto mark as read delay ([e261143](https://github.com/nextcloud/mail/commit/e2611434bb5b00eeb97e5f2931f2c5bb59190adf))



# [5.11.0-beta.1](https://github.com/nextcloud/mail/compare/v5.10.0-rc.1...v5.11.0-beta.1) (2026-07-23)


### Bug Fixes

* **a11y:** add missing ARIA labels to form inputs and buttons ([3023f78](https://github.com/nextcloud/mail/commit/3023f78b249417b66763bb9fa1151ecf82e5afcd))
* account settings section font size ([9ad7042](https://github.com/nextcloud/mail/commit/9ad7042a6d9594329e1990d13249b9c032e146d1))
* **AccountSettings:** overflow bug when using autoresponder checkbox ([768ff4c](https://github.com/nextcloud/mail/commit/768ff4c64bdfa277aef9775c1c51171de4ad60cc))
* adjust sender details styling and alignment in thread view ([e50927b](https://github.com/nextcloud/mail/commit/e50927b8eac554959039e5e7b8ddcdcb6da0dfc9))
* **ai:** migrate AiIntegrationsService off deprecated TextProcessing API ([2dc1683](https://github.com/nextcloud/mail/commit/2dc168355a9fe7edd4f1c29b970a18f91590533c))
* **attachments:** store uploads under account owner for delegated sends ([d78ef2c](https://github.com/nextcloud/mail/commit/d78ef2ceb23181b7cae7bfde6e775eb71e4421db))
* check tag while renaming ([cbc008d](https://github.com/nextcloud/mail/commit/cbc008df76f81a71a8fdf264c57b0ad96d7e4208))
* **composer:** do not re-insert signature when opening a draft ([9e36af9](https://github.com/nextcloud/mail/commit/9e36af99933a54d85a0dd1e521bb8b306d08140e))
* **delegation:** clean delegations on user deletion ([#13147](https://github.com/nextcloud/mail/issues/13147)) ([ef21807](https://github.com/nextcloud/mail/commit/ef21807e9debfa2a8e292437bd92315d23d3c283))
* **delegation:** show delegates' display names instead of usernames ([de41602](https://github.com/nextcloud/mail/commit/de4160213cbf88657752097a8c50c9449d7c5d75))
* **deps:** bump @nextcloud/cdav-library from ^2.2.0 to ^2.6.2 ([#13237](https://github.com/nextcloud/mail/issues/13237)) ([12a5919](https://github.com/nextcloud/mail/commit/12a5919db8f44dcda2dc754a8b940fc8075ac371))
* **deps:** bump address-rfc2822 from ^2.2.3 to ^2.2.4 ([#13042](https://github.com/nextcloud/mail/issues/13042)) ([e6f4e54](https://github.com/nextcloud/mail/commit/e6f4e543494506c94391b38f028ff00560dbeea5))
* **deps:** bump color-convert from ^2.0.1 to v3 ([cafd6ba](https://github.com/nextcloud/mail/commit/cafd6bafea53a35e385c4682177f7eb8df98e158))
* **deps:** bump dompurify from ^3.4.11 to v3.4.12 ([#13335](https://github.com/nextcloud/mail/issues/13335)) ([5e2fe71](https://github.com/nextcloud/mail/commit/5e2fe71ffa9d94ebec113079d78eebe281627eaf))
* **deps:** bump dompurify from ^3.4.8 to ^3.4.11 ([#13229](https://github.com/nextcloud/mail/issues/13229)) ([bea9841](https://github.com/nextcloud/mail/commit/bea98416790d07f411a938622fb72702f8bcb544))
* **deps:** bump dompurify from ^3.4.8 to v3.4.11 ([#13122](https://github.com/nextcloud/mail/issues/13122)) ([41eaf65](https://github.com/nextcloud/mail/commit/41eaf65f8f486326dfe636a481b499efccaefb2f))
* **deps:** bump html-to-text from ^9.0.5 to v10 ([f88a29f](https://github.com/nextcloud/mail/commit/f88a29fd1c2598d7685229d5e3055b0b7703f108))
* **deps:** bump js-base64 from ^3.7.8 to ^3.8.0 ([#13239](https://github.com/nextcloud/mail/issues/13239)) ([3172b34](https://github.com/nextcloud/mail/commit/3172b34a0eaa5557bcb0a66ffcaacab461bce1b5))
* **deps:** bump p-limit from ^6.2.0 to v7 ([86621a1](https://github.com/nextcloud/mail/commit/86621a148eb4b719bc68b061e4e655a481d0f242))
* **deps:** bump sabberworm/php-css-parser from ^9.3.0 to ^9.4.0 ([#13240](https://github.com/nextcloud/mail/issues/13240)) ([78b4966](https://github.com/nextcloud/mail/commit/78b49662074b46816b2cc66894a707baf3333431))
* **deps:** bump stylelint from ^17.9.1 to ^17.14.0 ([#13241](https://github.com/nextcloud/mail/issues/13241)) ([9d2803b](https://github.com/nextcloud/mail/commit/9d2803b80b18f6cc69c25fcf367f1f8c01a4a19b))
* **deps:** bump uuid from ^14.0.0 to ^14.0.1 ([#13230](https://github.com/nextcloud/mail/issues/13230)) ([94eb990](https://github.com/nextcloud/mail/commit/94eb9904afd968ea5811779859243f896b171c79))
* **deps:** Fix npm audit ([dbf837c](https://github.com/nextcloud/mail/commit/dbf837c80b953ef68528eca30772b7dd0cf35bd4))
* **deps:** Fix npm audit ([fd644ef](https://github.com/nextcloud/mail/commit/fd644ef6efc60653651e80384cbebd8865e02067))
* **dns:** Update public suffix list ([a49706f](https://github.com/nextcloud/mail/commit/a49706f485a89eb7794684a6ffd1961251d2f340))
* **dns:** Update public suffix list ([a33969f](https://github.com/nextcloud/mail/commit/a33969ffe1735c192eee341631173d3c65936534))
* **drafts:** preserve Bcc header when saving drafts ([6e98d88](https://github.com/nextcloud/mail/commit/6e98d88aa5e30a7df1a1ee006e5ee8a493dfefc0))
* **envelope:** show full summary on hover and refine AI notice ([2c27d7b](https://github.com/nextcloud/mail/commit/2c27d7b348bc856eb747236bc0044f244abdee23))
* Exclude shared mailboxes from special mailbox auto-detection ([54dda27](https://github.com/nextcloud/mail/commit/54dda275692faf07381aaa0cb071a448b3bcbe8a))
* fixed "ORGANIZER" in ICS generated by "Reply with meeting" and delivered to DAV endpoint ([13ef350](https://github.com/nextcloud/mail/commit/13ef35005c9599afe478ee5cd2f66973ab21bce2))
* hide "create task" option when no task calendar is available ([4cac1b8](https://github.com/nextcloud/mail/commit/4cac1b861a0a8e62d81d70d8494c89bc3ab95daa))
* **imap:** rate limit all IMAP server auth rejections ([99d9842](https://github.com/nextcloud/mail/commit/99d9842b0eebb795dc3c39257a7ea20dc95b21a6))
* **imap:** render inline images referenced only by Content-ID ([0b35738](https://github.com/nextcloud/mail/commit/0b35738e8620d66707ceb8d49c060b1530e98717))
* interactions in actions menu for mailboxes ([cf3350e](https://github.com/nextcloud/mail/commit/cf3350ee0ea3a23a6bbafc5efb5a9bed2d1043fa))
* **l10n:** Update translations from Transifex ([bf70f13](https://github.com/nextcloud/mail/commit/bf70f13edd9b2c05fd8d0ba00288fae0ce584bef))
* **l10n:** Update translations from Transifex ([93cfe2e](https://github.com/nextcloud/mail/commit/93cfe2e3526a853db1b28ee91d23938a279f697e))
* **l10n:** Update translations from Transifex ([2501bbf](https://github.com/nextcloud/mail/commit/2501bbfbda9e66c18d235dc9e1ad5974a405aefa))
* **l10n:** Update translations from Transifex ([da344a0](https://github.com/nextcloud/mail/commit/da344a0e2b9202b403bfc8075107cb275babaff0))
* **l10n:** Update translations from Transifex ([e50eedf](https://github.com/nextcloud/mail/commit/e50eedf20f48f3ca52b2878ddae645070a79650b))
* **l10n:** Update translations from Transifex ([1e1dd96](https://github.com/nextcloud/mail/commit/1e1dd96baba3c4524e2020b1473c78f4c841acab))
* **l10n:** Update translations from Transifex ([979e6a9](https://github.com/nextcloud/mail/commit/979e6a9d0b9e3abd93aede88dfd4d9d852b9610d))
* **l10n:** Update translations from Transifex ([4f229df](https://github.com/nextcloud/mail/commit/4f229df64c323f1f75efec9077d5083f8e461201))
* **l10n:** Update translations from Transifex ([d64ec2a](https://github.com/nextcloud/mail/commit/d64ec2a98886bdbb3fbaa0c81be71607f6d7365f))
* **l10n:** Update translations from Transifex ([4742cb1](https://github.com/nextcloud/mail/commit/4742cb11a73b5d6c8cef812be466c145c1bcb64b))
* **l10n:** Update translations from Transifex ([fc2c216](https://github.com/nextcloud/mail/commit/fc2c2163cee3aa3e3e3094328a97f0b2bdf2566b))
* **l10n:** Update translations from Transifex ([b017f4f](https://github.com/nextcloud/mail/commit/b017f4f7e1a7cf5d75d4d6d9e3c8fc894c335fc9))
* **l10n:** Update translations from Transifex ([96ac3ed](https://github.com/nextcloud/mail/commit/96ac3ed6962f48defcc1344ad132a28a2b7aa0fb))
* **l10n:** Update translations from Transifex ([97d2bc6](https://github.com/nextcloud/mail/commit/97d2bc6532cc97475c1e8b2bea50ceb71ace217f))
* **l10n:** Update translations from Transifex ([0241d3b](https://github.com/nextcloud/mail/commit/0241d3b0513f5d0fc4250d8e826ac49c04a216ce))
* **l10n:** Update translations from Transifex ([4662e6f](https://github.com/nextcloud/mail/commit/4662e6f65784eb60d52109bf9a11514dbe8001dd))
* **l10n:** Update translations from Transifex ([b4b5e03](https://github.com/nextcloud/mail/commit/b4b5e033d03ecc4230997dad0dc57a2a733e8a08))
* **l10n:** Update translations from Transifex ([b0a7e00](https://github.com/nextcloud/mail/commit/b0a7e005206e47b13233f92a2e0d319f0bcc03ce))
* **l10n:** Update translations from Transifex ([5ed4a0a](https://github.com/nextcloud/mail/commit/5ed4a0a687af961936d2edfac015efd94e4597b4))
* **l10n:** Update translations from Transifex ([d87b546](https://github.com/nextcloud/mail/commit/d87b546c6c29dd8290d56e860168a605216d622f))
* **l10n:** Update translations from Transifex ([f1c577b](https://github.com/nextcloud/mail/commit/f1c577bdd3f3a779267cc09ea1c34d21ad423ab1))
* **l10n:** Update translations from Transifex ([6043365](https://github.com/nextcloud/mail/commit/60433655ac772a8d89a64fbe12cb9d1d200aa239))
* **l10n:** Update translations from Transifex ([3f45fe0](https://github.com/nextcloud/mail/commit/3f45fe0bea65f2b960d4398fe0cac2629e4d04fc))
* **l10n:** Update translations from Transifex ([8868534](https://github.com/nextcloud/mail/commit/8868534ad2dacdf02189abd4d7e15b487cfa1697))
* **l10n:** Update translations from Transifex ([ab5268b](https://github.com/nextcloud/mail/commit/ab5268b5dd527d924c4871e3b926312760f3c514))
* **l10n:** Update translations from Transifex ([a0c1a95](https://github.com/nextcloud/mail/commit/a0c1a9522692a75b20126a05b0d95a5d0fe34879))
* **l10n:** Update translations from Transifex ([19cb9ff](https://github.com/nextcloud/mail/commit/19cb9ffeb12558f1c9289d25f92fa17063eeb8bc))
* moved "Delete thread" at the end of the contextual actions menu ([358fdf8](https://github.com/nextcloud/mail/commit/358fdf87e0377bbe536aae626bd682d769b858de))
* **oauth:** generate state token server-side before redirect ([c2ed79f](https://github.com/nextcloud/mail/commit/c2ed79f87fd8508c868c4547d43dc78179b40e39))
* Omit fileid for attachments ([c8e3de3](https://github.com/nextcloud/mail/commit/c8e3de38b1f3960588e70cdeef9ddf8cb1ccac0b))
* only pin favorites when it s not part of the query ([726601c](https://github.com/nextcloud/mail/commit/726601c73fbba2c71c80b67899f84ad8251f194a))
* **outbox:** reset status and failure flag on message update ([91fb1cc](https://github.com/nextcloud/mail/commit/91fb1cc0704abb2b02e4a5f9363582ba182ae934))
* **psalm:** adapt to updated OCP dev-master return types ([67d20f2](https://github.com/nextcloud/mail/commit/67d20f263f0ebd63f32e2ccca1975ba5718c6b0a))
* reply to own message addresses original recipient ([42eb49a](https://github.com/nextcloud/mail/commit/42eb49addb664bf4c9c2739f36e0446afb3911f4))
* reply to sender only ([45766ae](https://github.com/nextcloud/mail/commit/45766aef5136e9a734aa47ce5805ad15985ada57))
* resolve strict type issues flagged by Psalm 6 ([f86e2b8](https://github.com/nextcloud/mail/commit/f86e2b8091b82a01cefd9c1688e653604115e9c3)), closes [#11224](https://github.com/nextcloud/mail/issues/11224)
* restore sender copy-to-clipboard and fix thread subject alignment ([b0420e3](https://github.com/nextcloud/mail/commit/b0420e335f9c4a5be0a711c59c42d73ca648ef72)), closes [#12952](https://github.com/nextcloud/mail/issues/12952) [#12946](https://github.com/nextcloud/mail/issues/12946) [#12666](https://github.com/nextcloud/mail/issues/12666)
* search shortcut buttons having thier own space ([092567d](https://github.com/nextcloud/mail/commit/092567d6a639d0f0b7e1c86aa3a68f07ad160801))
* **sending:** preserve Bcc header in Sent mailbox copy ([d5540c2](https://github.com/nextcloud/mail/commit/d5540c255e7873cd317ca78f49c31b343f6fb23c))
* shortcut search buttons ([fabbf17](https://github.com/nextcloud/mail/commit/fabbf1770e169170190bf0b3071aa58770c12716))
* signature editor on mobile, enlarged menu for formatting options ([62aaa2d](https://github.com/nextcloud/mail/commit/62aaa2d226716934724e4c63f7fa73b7968e0775))
* small fix on the state of the action button to edit tags ([7610aa1](https://github.com/nextcloud/mail/commit/7610aa17a7cd8e6fea302190c22a9e63ef8d4e93))
* sorting of items in "Mail settings" dialog ([7cfbeaf](https://github.com/nextcloud/mail/commit/7cfbeafb0f2269d08bb5994d80e906a9d898414d))
* subfolder selection for quick actions ([f8dedb1](https://github.com/nextcloud/mail/commit/f8dedb197e67faa650ef896efa0d0981a22a3f52))
* **tags:** add accessible title to tag modal ([0a6eb9d](https://github.com/nextcloud/mail/commit/0a6eb9da79c0960dd867fc0c838c654b9ca1d7b3))
* **ui:** archive shortcut in unified mailboxes ([933a6da](https://github.com/nextcloud/mail/commit/933a6da3161b1928a9c9cc8009bd8a79110f6243))
* **ui:** build valid search query when toggling favorites sort ([569dfa4](https://github.com/nextcloud/mail/commit/569dfa45c41af476a5ffa8828ab527b94f967d14))
* **ui:** do not mount favorites list when sorting is off ([130e21f](https://github.com/nextcloud/mail/commit/130e21f7f124e136e230f9f613c2d86fce025132))
* **ui:** harden error handling for AI summaries ([a2bd5c4](https://github.com/nextcloud/mail/commit/a2bd5c43e395a57da7d058773d12c45abaebe45c))
* **ui:** improve quick actions modal design ([63d08c1](https://github.com/nextcloud/mail/commit/63d08c1ff86fc7f9050e54341eccbb43c44f7a8d))
* **ui:** rename beforeUnmount hooks back to beforeDestroy ([6ba42aa](https://github.com/nextcloud/mail/commit/6ba42aa9c3334a543977a0a16a5afd8955a1d29d)), closes [#13031](https://github.com/nextcloud/mail/issues/13031)
* **ui:** restore folder expand state after drag-and-drop ([de027b8](https://github.com/nextcloud/mail/commit/de027b8d00ce86f80f20a17e39028b58fd8dd388))
* **ui:** restore message loading position and slow hint ([a01b2f1](https://github.com/nextcloud/mail/commit/a01b2f1992da2cf2dd984de0f633de6fccb17392))
* **ui:** show favorites section based on the current folder ([72e4342](https://github.com/nextcloud/mail/commit/72e434212b9e6b94bc3a7892e3616e07c7b30335))
* **ui:** unset error state after account setting update ([9231abe](https://github.com/nextcloud/mail/commit/9231abec91dea5fe2b67ca3ae6b06e676567049b))
* validating email addresses from Contacts ([4f33d3f](https://github.com/nextcloud/mail/commit/4f33d3f08191d43d4e17fae63c48b154f7456eca))
* visualization of multiple attachments ([ccb8a65](https://github.com/nextcloud/mail/commit/ccb8a652a4af456f5f08a60d6cbbde1d9f3c3f6f))
* whitespaces in visualization of plaintext email ([9d297bd](https://github.com/nextcloud/mail/commit/9d297bdc2e13a8d2f2ccd9a1c9637aa36b9db96b))


### Features

* Add 'copy direct link' action to message menu ([1cb78a3](https://github.com/nextcloud/mail/commit/1cb78a309eb65ce01a3404f4325b4c3e57e8efd1))
* adds drag, drop and pasting of attachments ([16d4a09](https://github.com/nextcloud/mail/commit/16d4a09889490fa243a8047e2f5b588972c42bc4))
* adds heading shortcuts ([3a6ccd4](https://github.com/nextcloud/mail/commit/3a6ccd486a8ad731b4bca1fcc57ca5377904b907))
* capturing Ctrl+S key on email composer to save draft ([b38b41f](https://github.com/nextcloud/mail/commit/b38b41fa77ecbdd016433545dd32f538c76cb7a9))
* **editor:** preserve arbitrary font sizes and families in content ([cd3b8c5](https://github.com/nextcloud/mail/commit/cd3b8c5d6931867363b87da6e309a2b96fff8fac))
* jmap support - initial ([61bfd97](https://github.com/nextcloud/mail/commit/61bfd975681afa6b4c969028b1f82a11124c9a11))
* save email as .eml file in Files ([81ef139](https://github.com/nextcloud/mail/commit/81ef139b4a89990fa3b94460771b49e861439878))
* unified attachments (as file and as link) from Files ([db12725](https://github.com/nextcloud/mail/commit/db127252cf61dd2b17e807a0a57f888b6282a081))


### Performance Improvements

* caching a bit missing avatars ([019854c](https://github.com/nextcloud/mail/commit/019854c300a5d03fd9f1ac902eb800b8f55c7f4c))
* **frontend:** prevent overlapping background inbox syncs ([#13129](https://github.com/nextcloud/mail/issues/13129)) ([39fd543](https://github.com/nextcloud/mail/commit/39fd543dc6a3ab41a1fed54e97d5691516cc931c))
* reduce multiple ID IMAP commands by Horde client ([64bf799](https://github.com/nextcloud/mail/commit/64bf799620b1d757115452c0ac57f9b8c1453cd8))



# [5.10.0-rc.1](https://github.com/nextcloud/mail/compare/v5.9.0-rc.1...v5.10.0-rc.1) (2026-06-17)


### Bug Fixes

* **delegation:** missing mailbox id in audit log ([57c1d41](https://github.com/nextcloud/mail/commit/57c1d41b60064016f92ad2f79047dcbb8d177e51))
* deleting a message should move the focus one below ([b2bbd4e](https://github.com/nextcloud/mail/commit/b2bbd4e29f13b774bacb963bedc44e4e6c2911a6))
* **deps:** bump @nextcloud/vue from ^8.38.0 to ^8.39.0 ([cb6c2e2](https://github.com/nextcloud/mail/commit/cb6c2e23a72df9e6d5a983174a005ef99e848856))
* **deps:** bump dompurify from ^3.4.2 to ^3.4.7 ([#13043](https://github.com/nextcloud/mail/issues/13043)) ([5845e27](https://github.com/nextcloud/mail/commit/5845e270b21757762b42d01aa5424a5718bdff17))
* **deps:** bump dompurify from ^3.4.8 to v3.4.9 ([3355ac5](https://github.com/nextcloud/mail/commit/3355ac532693504453f5b19d0ef4af38ffc3fc39))
* **deps:** bump vitest from ^3.2.4 to v4 ([5e31000](https://github.com/nextcloud/mail/commit/5e3100021605ff4ba4c47a7e699b09673e6a9c58))
* disable CSRF check for message-id deeplinks ([86a46a9](https://github.com/nextcloud/mail/commit/86a46a9c09c3983db1057151bb3bb30417613a4f))
* **dns:** Update public suffix list ([b45cf9b](https://github.com/nextcloud/mail/commit/b45cf9b63fe21ea152c85e253a2441de6d900759))
* **frontend:** log swallowed errors in catch blocks ([79629b6](https://github.com/nextcloud/mail/commit/79629b60cb1aa755b1361575e7d6f9c63ed3a3af))
* **l10n:** Update translations from Transifex ([b133d88](https://github.com/nextcloud/mail/commit/b133d883fccc016048a1b2a243e4181274a2a17f))
* **l10n:** Update translations from Transifex ([1e9d3e8](https://github.com/nextcloud/mail/commit/1e9d3e829c3d66c54dd4c5e15162b71ea7652779))
* **l10n:** Update translations from Transifex ([35839ac](https://github.com/nextcloud/mail/commit/35839ac152de3e0221497743de668ad3aa44ca05))
* **l10n:** Update translations from Transifex ([f68b723](https://github.com/nextcloud/mail/commit/f68b7238c24c1b9cd6f281a0a241abaed01a51ca))
* **l10n:** Update translations from Transifex ([8f7f7c9](https://github.com/nextcloud/mail/commit/8f7f7c99f967d8a4c8b2f8919f0331bd2fb33656))
* **l10n:** Update translations from Transifex ([4a4104b](https://github.com/nextcloud/mail/commit/4a4104b1d0ac52dfb104c66e8d7b72e74e3aa5dd))
* **l10n:** Update translations from Transifex ([c9ee373](https://github.com/nextcloud/mail/commit/c9ee3732149ae62141e093633bca6c93a50eef1d))
* **l10n:** Update translations from Transifex ([f9f5dde](https://github.com/nextcloud/mail/commit/f9f5dde5be1e759e30cebfe02d5022402c3b1919))
* **l10n:** Update translations from Transifex ([b4764be](https://github.com/nextcloud/mail/commit/b4764bea3d51e2cdcc4915747e3301b66ea3f9cd))
* **l10n:** Update translations from Transifex ([04d1a48](https://github.com/nextcloud/mail/commit/04d1a48007a67902441f8d65e3e133de19a67e2f))
* **l10n:** Update translations from Transifex ([7e4eab6](https://github.com/nextcloud/mail/commit/7e4eab620aa9931d6141b1febab6d512653e5bf9))
* **l10n:** Update translations from Transifex ([809d826](https://github.com/nextcloud/mail/commit/809d826ae9e7b08d289c4ae519a7982459b6464f))
* **l10n:** Update translations from Transifex ([7551ba5](https://github.com/nextcloud/mail/commit/7551ba5e8af95a1019b34386eaac814b1a48774f))
* **l10n:** Update translations from Transifex ([9d67a65](https://github.com/nextcloud/mail/commit/9d67a65f9ed59c6799687feab14236e917c8e9d0))
* mail printing ([47820ad](https://github.com/nextcloud/mail/commit/47820ad24482622c1c9e5593186a76ccd09595a0))
* **smtp:** handle non ascii sender names ([f9803f9](https://github.com/nextcloud/mail/commit/f9803f9fbd043de726b08f1bdc04a7795a8a7f00))
* **ui:** prefer sans-serif over Noto Color Emoji for text rendering ([3473b1d](https://github.com/nextcloud/mail/commit/3473b1dfdb05602ea4baaee0e1a5c6e9c0e0bd75))
* **ui:** prevent type error during shortkey usage ([c9cbc09](https://github.com/nextcloud/mail/commit/c9cbc098a0ea38db1ed2ab87b58a17e9865f3575))
* **ui:** restore isSubscribed getter on mailbox update ([c44f12b](https://github.com/nextcloud/mail/commit/c44f12b2f294d04cac1c73b41b68d6f9ce8e9af1))
* **ui:** sub-mailbox drops blocked by parent cascade ([0e81d91](https://github.com/nextcloud/mail/commit/0e81d91f3b4f2a86a2fa80e08f63907f104978f8))


### Features

* add ai hint on reply with meeting when ai is used ([fe60745](https://github.com/nextcloud/mail/commit/fe607453a5a320e8324e1c81a2c6f353bde4917a))
* **ui:** add password change shortcut to server settings ([ac447f2](https://github.com/nextcloud/mail/commit/ac447f2e6e3acacbaeba28b585046ed253edaa6b))



# [5.9.0-rc.1](https://github.com/nextcloud/mail/compare/v5.9.0-alpha.1...v5.9.0-rc.1) (2026-05-27)


### Bug Fixes

* **api:** validate targetPath is an existing folder on saveAttachment ([0f5d81c](https://github.com/nextcloud/mail/commit/0f5d81cf8ae5994f36d2364088c02834e18bce4e))
* **deps:** Fix npm audit ([45b32cf](https://github.com/nextcloud/mail/commit/45b32cfb49e03a1bff58d6a08155cfacb691acef))
* **dns:** Update public suffix list ([119a96b](https://github.com/nextcloud/mail/commit/119a96bec966268116776044c6866dc547a801ff))
* **l10n:** Update translations from Transifex ([9b6ba58](https://github.com/nextcloud/mail/commit/9b6ba5871b0895c9a15e88131921d4228ee45200))
* **l10n:** Update translations from Transifex ([fba5807](https://github.com/nextcloud/mail/commit/fba580735f9f0b89269b7885adb00a264c4ee397))
* **l10n:** Update translations from Transifex ([b37655d](https://github.com/nextcloud/mail/commit/b37655d8d5fd9ad84f2ddb1ef94b2e60e7488140))
* **l10n:** Update translations from Transifex ([0367a07](https://github.com/nextcloud/mail/commit/0367a07118c904d5522a9047520104145ec7f219))
* **package:** exclude dev config and patch files from release tarball ([6d20e3f](https://github.com/nextcloud/mail/commit/6d20e3f06afb127e5e5f19fca8fd6a810747eb46))
* **ui:** add NcModal name prop to SmimeCertificateModal for accessibility ([525c3ab](https://github.com/nextcloud/mail/commit/525c3ab9d53f19082c137cc0050f4038c54f0b70))
* **ui:** use v-model for assistance setting switches ([9bbae7d](https://github.com/nextcloud/mail/commit/9bbae7d7d55a5e22f0c1f67e1d58f987ffe80233))


### Features

* add notifications for account delegation ([2e1ddae](https://github.com/nextcloud/mail/commit/2e1ddaec2d45636f69a70c338fe5caa7b659ffd2))
* **deps:** Add Nextcloud 35 support ([e3dcc0e](https://github.com/nextcloud/mail/commit/e3dcc0e0ac3b644199abb36def63c6737a89919c))
* **ui:** paste or copy several e-mail addresses into address fields at once ([98f6282](https://github.com/nextcloud/mail/commit/98f6282008460663bd312d66d4398ae01aa7c188))



# [5.9.0-alpha.1](https://github.com/nextcloud/mail/compare/v5.9.0-dev.1...v5.9.0-alpha.1) (2026-05-18)


### Bug Fixes

* **auth:** detect and warn about MS accounts without oauth setup ([836b36a](https://github.com/nextcloud/mail/commit/836b36afa096a89334986653fff2f8a3d3c69b9c))
* correct favorite/unfavorite bulk action logic ([fcb160a](https://github.com/nextcloud/mail/commit/fcb160ac78f58e93df9c2cddcf2189a81b42c876)), closes [#12149](https://github.com/nextcloud/mail/issues/12149)
* **deps:** Fix npm audit ([8df6bdf](https://github.com/nextcloud/mail/commit/8df6bdf5f161345ce4d64b472ff05fa6f1ac79a6))
* **dns:** Update public suffix list ([23d0823](https://github.com/nextcloud/mail/commit/23d0823dd1d930fbaf72b93c089b30c6622e5661))
* **imap:** log number of connections during CLI sync ([d9c240c](https://github.com/nextcloud/mail/commit/d9c240cac5ea17029c8272707614de1ae63a88d1))
* **l10n:** Update translations from Transifex ([7838385](https://github.com/nextcloud/mail/commit/78383856e07df0c2a7ba0bd2f7f8e66b7ddcf69c))
* **l10n:** Update translations from Transifex ([203ce36](https://github.com/nextcloud/mail/commit/203ce3603f6abf3640dbc4856e422162a55e5531))
* **l10n:** Update translations from Transifex ([c6b89ed](https://github.com/nextcloud/mail/commit/c6b89edbcbe08ec9d9e7cadf3aa89d148728a4c2))
* **l10n:** Update translations from Transifex ([8cb01dc](https://github.com/nextcloud/mail/commit/8cb01dc41e437aa9e0aeee6bf9cfe20cefd71b8f))
* **l10n:** Update translations from Transifex ([17d048a](https://github.com/nextcloud/mail/commit/17d048a2deac844415f28d98e7bc5cd7bf3d3a3c))
* **l10n:** Update translations from Transifex ([40cc7c2](https://github.com/nextcloud/mail/commit/40cc7c2469ef49a470cbbe2a9b5b5e9b574f26c7))
* **l10n:** Update translations from Transifex ([af4c704](https://github.com/nextcloud/mail/commit/af4c704e8653a70b56784bb15a3c1a78b377078e))
* **lint:** fix all lint errors introduced by recipient display changes ([f19e780](https://github.com/nextcloud/mail/commit/f19e780abfa5df2a01d4805707deee2c22a03ae0))
* Load translations via filesystem path ([042cc1e](https://github.com/nextcloud/mail/commit/042cc1e468f771018a86c043141f1e61ebea8e17))
* Modal open bug ([5f21187](https://github.com/nextcloud/mail/commit/5f21187f8458322e5be8ae3728cb4d9156eceff3))
* **thread:** address PR review comments ([dcbf341](https://github.com/nextcloud/mail/commit/dcbf3414f3cf4973304aa64156ed6f23fcb1a6d2))
* **thread:** address review feedback on recipient CSS ([478f2f6](https://github.com/nextcloud/mail/commit/478f2f6011ce1dae128de9a7a28fa0b065583322))
* **thread:** collapse recipients by default behind toggle chevron ([13041d9](https://github.com/nextcloud/mail/commit/13041d9f913c8cea46adff73e028cb4a7977a964))
* **thread:** move recipient bubbles outside router-link to fix click handling ([971a59d](https://github.com/nextcloud/mail/commit/971a59dec9534917cb608c90fd27a9adfe992e83))
* **thread:** polish sender/recipients display in thread envelope ([d02a261](https://github.com/nextcloud/mail/commit/d02a2618bfabd715998110c14c4bdfb3aa64b374))
* **thread:** size recipient bubbles to 24px via CSS overrides ([2add2e4](https://github.com/nextcloud/mail/commit/2add2e4f0800570122ffa492ff64a1e06df9a785))
* **ui:** close attachment actions menu after clicking Download or Save to Files ([dade396](https://github.com/nextcloud/mail/commit/dade396308420d2507f75ab7491782572f18c85e))


### Features

* add delegation ([cf3bd8b](https://github.com/nextcloud/mail/commit/cf3bd8bf04307bcc91c28dc98928f171eca1a475))
* add html and source editing support ([0eaad6f](https://github.com/nextcloud/mail/commit/0eaad6fb1f1408d1b17a3a3ceca27583f5b5fac2))
* **Agents.md:** add styling instructions ([5dd4fd1](https://github.com/nextcloud/mail/commit/5dd4fd14cf85b420685a3e4915255d7167a40c03))
* Keep inline images on forwarding ([bcf94f4](https://github.com/nextcloud/mail/commit/bcf94f40267edb19b96a3c1d03297cf28fd1e51b))
* **thread:** match design spec from [#4258](https://github.com/nextcloud/mail/issues/4258) ([14fdd9a](https://github.com/nextcloud/mail/commit/14fdd9ab94d3fee82eff3ca71b4fd644094de49f))
* **thread:** show per-message To/Cc/Bcc recipients in thread view ([332ffef](https://github.com/nextcloud/mail/commit/332ffefd5c42d6b387b00834d0d167b3531c173c)), closes [#11305](https://github.com/nextcloud/mail/issues/11305) [#9311](https://github.com/nextcloud/mail/issues/9311) [#4258](https://github.com/nextcloud/mail/issues/4258)


### Performance Improvements

* **imap:** reuse client connection during initial sync ([c0f3a79](https://github.com/nextcloud/mail/commit/c0f3a79ff0e5a4bf6ef022677bf1417e66be851e))



# [5.9.0-dev.1](https://github.com/nextcloud/mail/compare/v5.8.0-alpha.1...v5.9.0-dev.1) (2026-05-06)


### Bug Fixes

* **l10n:** Update translations from Transifex ([e27a4ad](https://github.com/nextcloud/mail/commit/e27a4addb73ea82d3500844297658ac47447028b))



# [5.8.0-alpha.1](https://github.com/nextcloud/mail/compare/v5.7.0-rc.1...v5.8.0-alpha.1) (2026-05-05)


### Bug Fixes

* **AccountService:** Invalidate cache after account creation/change/deletion ([f205e15](https://github.com/nextcloud/mail/commit/f205e1529b55a5d199589e5e90d758e3019d3b23))
* **account:** use classification state from account ([662eeff](https://github.com/nextcloud/mail/commit/662eeff58c7196b01dfe8ace35a9765bf86ca05d))
* adding smart reply text when reply all ([1c32ab1](https://github.com/nextcloud/mail/commit/1c32ab15920853ad4c81056e1a58e5dd32ba200b))
* **agents.md:** adjust license ([380a961](https://github.com/nextcloud/mail/commit/380a961ff60008270f1df98b071544e68e36643a))
* **ai:** handle invalid JSON and possible null for smart replies ([27e443b](https://github.com/nextcloud/mail/commit/27e443b66369afbdb538cf9e9ce47f259bd1de61))
* **attachementNames:** lower log level ([22a111f](https://github.com/nextcloud/mail/commit/22a111fd5051421279fd7237daac903e557a2293))
* **attachements:** unify icons with the rest of nextcloud ([ea58f99](https://github.com/nextcloud/mail/commit/ea58f9963bd620e62e52ab9c78ecb20e8409d0f0))
* **autocomplete:** respect privacy settings for sharing ([b7e6088](https://github.com/nextcloud/mail/commit/b7e608827e355c416069f3a3b6a306aee6d113f4))
* Avoid undefined array key for address list ([f3497f8](https://github.com/nextcloud/mail/commit/f3497f824df3781400bb5ceb6ae4c40fddf03501))
* Broken encryption with Mailvelope ([4b543b4](https://github.com/nextcloud/mail/commit/4b543b4719341f2e0cf0f01b325e88c37e138c51))
* **cache:** expire the IMAP ratelimit keys via TTL ([f1ac885](https://github.com/nextcloud/mail/commit/f1ac8858927a560df03fc76e4950d8e24896219e))
* **ckeditor:** Better matching for CKEditor translations ([990f94a](https://github.com/nextcloud/mail/commit/990f94ad09d646c27de6a3ed33c062b4d9f7ecc9))
* clean text blocks on user deletion ([93b07d4](https://github.com/nextcloud/mail/commit/93b07d4c45cdaa2377d407d8b7944b0b321183d6))
* compact view UI fixes ([d8cec2c](https://github.com/nextcloud/mail/commit/d8cec2c744fbf94fb4e255c9da229a0fd5c4f120))
* **composer:** Adjust border color of vertical separator to be in line with other borders ([71d88f2](https://github.com/nextcloud/mail/commit/71d88f2c0b8b3d30bf60f84d7ed3db9862eff440))
* **composer:** Adjust border colors of CKEditor element to be in line with other borders ([496b8f6](https://github.com/nextcloud/mail/commit/496b8f654953ef51ef2906165da55a6c32f59291))
* **composer:** Don't show 'No results' dropdown when To/Cc/Bcc focused, only with search term put in ([6e78828](https://github.com/nextcloud/mail/commit/6e788289f2ab89dfe2191d377e477aa9f6e4bffb))
* **composer:** Forwarding emails with attachments ([4dd6a0e](https://github.com/nextcloud/mail/commit/4dd6a0e766831ea1b91b01c2fc71335fb0e85705))
* **composer:** handle missing message body gracefully ([1d40201](https://github.com/nextcloud/mail/commit/1d402012a443e7fd343f9412f511208fc2f1ca43))
* **Composer:** make initial focus be on to field ([010f648](https://github.com/nextcloud/mail/commit/010f6485bad8fa9c2ad95616ba1b6d5ac5ad4f70))
* **composer:** Use v-model for send later radio buttons ([bb99cfa](https://github.com/nextcloud/mail/commit/bb99cfa7404a08e80a543813c7d6511127bdf1b6))
* **contactsIntegration:** avoid incorrect cache results ([ae4af81](https://github.com/nextcloud/mail/commit/ae4af81430e0cf0de04b771a20ef910bd01ab93c))
* **contacts:** Use correct default for shareapi_allow_share_dialog_user_enumeration ([2e8ed36](https://github.com/nextcloud/mail/commit/2e8ed36f10f5f01c8ff3a26a4ac8949a4b4a2e6d))
* Copilot suggestions ([3c7341f](https://github.com/nextcloud/mail/commit/3c7341f44b1760126846881586e16e168b9aed09))
* **db:** add missing messages table index for Postgres ([747cf7d](https://github.com/nextcloud/mail/commit/747cf7dd6a7414a7e19b78fa4377ec9fd5789d6a))
* **db:** refactor delete by alias to separate queries ([8f3fcd4](https://github.com/nextcloud/mail/commit/8f3fcd4f611770ebbf5bd485efa2236afbb54d35))
* **db:** widen recipients table index for email+type+message_id ([19514ac](https://github.com/nextcloud/mail/commit/19514ac550a18741aef7dd8d8b15ef62c48d78ae))
* **deps:** bump @iframe-resizer/child from 5.5.7 to ^5.5.8-beta.2 ([#12350](https://github.com/nextcloud/mail/issues/12350)) ([396b3ea](https://github.com/nextcloud/mail/commit/396b3eae4a32686f247c9bdf513f9d7dd88f10b1))
* **deps:** bump @iframe-resizer/child from 5.5.8 to ^5.5.8 ([#12377](https://github.com/nextcloud/mail/issues/12377)) ([7618a40](https://github.com/nextcloud/mail/commit/7618a40010869c826346ae76b0ee4e57fdc57ddc))
* **deps:** bump @iframe-resizer/child from 5.5.8 to ^5.5.9 ([#12444](https://github.com/nextcloud/mail/issues/12444)) ([912105c](https://github.com/nextcloud/mail/commit/912105cc5f3b311e41ab6b82fe170a3583be464c))
* **deps:** bump @iframe-resizer/parent from 5.5.7 to ^5.5.8-beta.2 ([#12351](https://github.com/nextcloud/mail/issues/12351)) ([26ed10a](https://github.com/nextcloud/mail/commit/26ed10a41f56da1c860ab0260576fa320b821af7))
* **deps:** bump @iframe-resizer/parent from 5.5.8 to ^5.5.8 ([#12389](https://github.com/nextcloud/mail/issues/12389)) ([0c6b4d1](https://github.com/nextcloud/mail/commit/0c6b4d13984810824eba8538f75800c776224cad))
* **deps:** bump @iframe-resizer/parent from 5.5.9 to ^5.5.9 ([#12478](https://github.com/nextcloud/mail/issues/12478)) ([29cfec6](https://github.com/nextcloud/mail/commit/29cfec6cefdb1ca99391ca1c0e15d53bdb841d4f))
* **deps:** bump @nextcloud/auth from 2.5.3 to ^2.6.0 ([#12758](https://github.com/nextcloud/mail/issues/12758)) ([789eb32](https://github.com/nextcloud/mail/commit/789eb321875d9bd9ca42012c3e2a9681f0091eb0))
* **deps:** bump @nextcloud/axios from 2.5.2 to ^2.6.0 ([#12837](https://github.com/nextcloud/mail/issues/12837)) ([3b9474c](https://github.com/nextcloud/mail/commit/3b9474ccb57296ec12ef30de8c5089116dc904ee))
* **deps:** bump @nextcloud/calendar-js from 8.1.4 to ^8.1.6 ([889e313](https://github.com/nextcloud/mail/commit/889e31327bcec9de65c1121b6b1c216a3a45d47a))
* **deps:** bump @nextcloud/cdav-library from 2.1.1 to ^2.2.0 ([#12759](https://github.com/nextcloud/mail/issues/12759)) ([41d27cc](https://github.com/nextcloud/mail/commit/41d27cc6755cea0a501621051d25b5c32295c978))
* **deps:** bump @nextcloud/sharing from 0.3.0 to ^0.4.0 ([efab69f](https://github.com/nextcloud/mail/commit/efab69fe258db00c1c7a3c191761fdb9a3e6f2a6))
* **deps:** bump @nextcloud/timezones from 0.2.0 to v1 ([6eb78b9](https://github.com/nextcloud/mail/commit/6eb78b992297a72e9862367304b95facc9ffe368))
* **deps:** bump @nextcloud/vue from 8.36.0 to ^8.36.0 ([d68bbc6](https://github.com/nextcloud/mail/commit/d68bbc69e069dc9767970ce00e127046b6e1e229))
* **deps:** bump @nextcloud/vue from 8.37.0 to ^8.37.0 ([fdd6478](https://github.com/nextcloud/mail/commit/fdd6478797e818ace28eb2c2a88c5615d081c9d8))
* **deps:** bump @nextcloud/vue from 8.38.0 to ^8.38.0 ([c142309](https://github.com/nextcloud/mail/commit/c142309f43496b6fe1a95da34baf355c3a91d94e))
* **deps:** bump bamarni/composer-bin-plugin from 1.8.3 to ^1.9.1 ([#12847](https://github.com/nextcloud/mail/issues/12847)) ([cc683c1](https://github.com/nextcloud/mail/commit/cc683c181c76bd66cdfce3cdc7b9be1024cca9bb))
* **deps:** bump bytestream/horde-imap-client from 2.33.6 to ^2.33.7 ([#12627](https://github.com/nextcloud/mail/issues/12627)) ([06fd337](https://github.com/nextcloud/mail/commit/06fd3372f0095de252f02f2c55664418699e12b7))
* **deps:** bump bytestream/horde-imap-client from 2.33.7 to ^2.34.0 ([#12675](https://github.com/nextcloud/mail/issues/12675)) ([56e76df](https://github.com/nextcloud/mail/commit/56e76df878f2469128d8daf99e10a0a37d07b3eb))
* **deps:** bump bytestream/horde-imap-client from 2.34.0 to ^2.34.1 ([#12798](https://github.com/nextcloud/mail/issues/12798)) ([834a0a6](https://github.com/nextcloud/mail/commit/834a0a65330b86a0a7030628b5c66e5530cc1df5))
* **deps:** bump bytestream/horde-mime from 2.14.0 to ^2.14.1 ([87d83e8](https://github.com/nextcloud/mail/commit/87d83e897243e9c09731b116f72748551c790e0a))
* **deps:** bump ckeditor from v45 to v46 ([6884f5b](https://github.com/nextcloud/mail/commit/6884f5b2512ed91c0d74cda8f4031da8c44156dc))
* **deps:** bump ckeditor5 from 46.1.1 to v47 ([e6fc646](https://github.com/nextcloud/mail/commit/e6fc6467b48ff721a03d1666fc8afd48d90093bc))
* **deps:** bump ckeditor5 from 47.6.1 to ^47.6.1 ([#12704](https://github.com/nextcloud/mail/issues/12704)) ([682ad03](https://github.com/nextcloud/mail/commit/682ad03814433a1ae2564a8373fda5b0d72179a1))
* **deps:** bump ckeditor5 from 47.6.2 to ^47.6.2-alpha.0 ([#12730](https://github.com/nextcloud/mail/issues/12730)) ([cc00d75](https://github.com/nextcloud/mail/commit/cc00d75505b639c704e98633582b332eb317e18a))
* **deps:** bump core-js from 3.48.0 to ^3.49.0 ([#12760](https://github.com/nextcloud/mail/issues/12760)) ([660f2ff](https://github.com/nextcloud/mail/commit/660f2fffac7aaaf957f26cae01838e6de4221fc1))
* **deps:** bump dompurify from 3.3.1 to v3.3.2 ([#12521](https://github.com/nextcloud/mail/issues/12521)) ([68d4a79](https://github.com/nextcloud/mail/commit/68d4a799b84b27822cbca1fb1f0bd3a1ab5825ef))
* **deps:** bump dompurify from 3.3.2 to ^3.3.3 ([#12653](https://github.com/nextcloud/mail/issues/12653)) ([1316686](https://github.com/nextcloud/mail/commit/1316686d5ac9aaa9437052f9660a2e765ccf2e5e))
* **deps:** bump dompurify from 3.3.3 to v3.4.0 ([#12744](https://github.com/nextcloud/mail/issues/12744)) ([8a96e08](https://github.com/nextcloud/mail/commit/8a96e082cf4edc459350027a4628cd78135c66c1))
* **deps:** bump dompurify from 3.4.0 to ^3.4.0 ([#12761](https://github.com/nextcloud/mail/issues/12761)) ([675d538](https://github.com/nextcloud/mail/commit/675d538a37c295ebf0020ccfeeff445f9a83b3f5))
* **deps:** bump dompurify from 3.4.1 to ^3.4.1 ([#12827](https://github.com/nextcloud/mail/issues/12827)) ([3c9adc6](https://github.com/nextcloud/mail/commit/3c9adc6aa80c7efa148c669a4153e41dc0ae731a))
* **deps:** bump dompurify from 3.4.1 to ^3.4.2 ([#12869](https://github.com/nextcloud/mail/issues/12869)) ([cf0f574](https://github.com/nextcloud/mail/commit/cf0f57409ada028d741c187db8391084a67bd5f1))
* **deps:** bump flatted from 3.3.3 to 3.4.2 ([#12659](https://github.com/nextcloud/mail/issues/12659)) ([ff40a35](https://github.com/nextcloud/mail/commit/ff40a35d4c9398e09e1f9cc2f113071b0d0d903c))
* **deps:** bump lodash from 4.17.23 to v4.18.1 ([#12693](https://github.com/nextcloud/mail/issues/12693)) ([3d45186](https://github.com/nextcloud/mail/commit/3d451865b93ad3742dd76f4bd6f86cc5d0d8f6e4))
* **deps:** bump lodash from 4.18.1 to ^4.18.1 ([#12731](https://github.com/nextcloud/mail/issues/12731)) ([679effc](https://github.com/nextcloud/mail/commit/679effcb68a12bdb79d762afea51f9e21c905c04))
* **deps:** bump node-forge from 1.3.3 to v1.4.0 ([#12663](https://github.com/nextcloud/mail/issues/12663)) ([fb5b0e6](https://github.com/nextcloud/mail/commit/fb5b0e602a1e2b265af862123cb254e6b7566b3f))
* **deps:** bump node-forge from 1.4.0 to ^1.4.0 ([#12752](https://github.com/nextcloud/mail/issues/12752)) ([3330a0b](https://github.com/nextcloud/mail/commit/3330a0b45939edf348715741207f9929c2e753d5))
* **deps:** bump rollup from 4.52.4 to 4.60.0 ([#12658](https://github.com/nextcloud/mail/issues/12658)) ([dfd6a36](https://github.com/nextcloud/mail/commit/dfd6a36b2277ec31d865fb7a5fca6e818dc7923f))
* **deps:** bump sabberworm/php-css-parser from 8.9.0 to v9 ([d32bef1](https://github.com/nextcloud/mail/commit/d32bef15e529e6ba89cc594ad50f243749224e42))
* **deps:** bump stylelint from 17.9.1 to ^17.8.0 ([#12851](https://github.com/nextcloud/mail/issues/12851)) ([dceef09](https://github.com/nextcloud/mail/commit/dceef09db387cc6daa55e51f5a0dd9c89a1b85a7))
* **deps:** bump stylelint from 17.9.1 to ^17.9.1 ([#12870](https://github.com/nextcloud/mail/issues/12870)) ([0685aa5](https://github.com/nextcloud/mail/commit/0685aa5324cb671034e653ae482c11fab00d7b52))
* **deps:** bump uuid from 11.1.0 to v14 ([6e98a10](https://github.com/nextcloud/mail/commit/6e98a10c7d15067b285895f4a1ae995a0503279a))
* **deps:** Fix npm audit ([0c92bdb](https://github.com/nextcloud/mail/commit/0c92bdb20aa8e0a2c656f682bf4fdc348acfbcaf))
* **deps:** Fix npm audit ([38e8a60](https://github.com/nextcloud/mail/commit/38e8a6059f31f16ce569bb89e2a9d80acd47e9f9))
* **deps:** Fix npm audit ([3809bc3](https://github.com/nextcloud/mail/commit/3809bc35bfb9c3ad6d1fcc6077fb68d400fe89b1))
* **deps:** Fix npm audit ([3bab2ea](https://github.com/nextcloud/mail/commit/3bab2eaa703c93e0370b37ece6cb042844efdd73))
* **deps:** Update symfony/process to fix MSYS2 argument escaping vulnerability ([e1e288f](https://github.com/nextcloud/mail/commit/e1e288fb8427e2b3108f888fe869b0a07029c93e))
* **deps:** update webpack-cli to v6 ([3b43ed9](https://github.com/nextcloud/mail/commit/3b43ed90afba2e6c541e2f0d67403c8f494cfa33))
* **dns:** Update public suffix list ([7efd7f3](https://github.com/nextcloud/mail/commit/7efd7f39ca23deb268ab6918e31be047b9fe3b9e))
* **dns:** Update public suffix list ([064b615](https://github.com/nextcloud/mail/commit/064b615d6ae879e57231fb115492e54f2a46e42d))
* **dns:** Update public suffix list ([3e660c7](https://github.com/nextcloud/mail/commit/3e660c71ebbf740842038317c75263aca2ec75f9))
* **dns:** Update public suffix list ([c46c0c0](https://github.com/nextcloud/mail/commit/c46c0c0eeae2bf9b09fbed0472ffa07b2e7811ce))
* **dns:** Update public suffix list ([23d0ebf](https://github.com/nextcloud/mail/commit/23d0ebfc7ea82906b1647455fde6748e6e26999f))
* **dns:** Update public suffix list ([c583ad5](https://github.com/nextcloud/mail/commit/c583ad5159a4de8a634d7f7da8516e1c3f17a96e))
* Dont hijack mailto links ([3c025c9](https://github.com/nextcloud/mail/commit/3c025c94f6989364311a48f6f5aa1ebc45506ee9))
* **drag-and-drop:** track all droppable-mailbox directive instances independently ([6729ad8](https://github.com/nextcloud/mail/commit/6729ad88d7e3c8d0a942e641b208f3398a0ebb09))
* Fix deprecation warnings when using PHP >= 8.5 ([6f33f46](https://github.com/nextcloud/mail/commit/6f33f4673fbd3f12e519db8caaf3889d816ea996))
* Handle SmimeDecryptException when getting attachments ([4e7e9e0](https://github.com/nextcloud/mail/commit/4e7e9e03cd40d06ea912b1ce215f09fe8fd47c18))
* **http:** guard against more null users in controllers ([50cef92](https://github.com/nextcloud/mail/commit/50cef92ce36849d55a83f9c2c25d16a5cce0fbb0))
* **http:** guard against null user in MailboxesController ([a602571](https://github.com/nextcloud/mail/commit/a60257198725ab372baa74e9e42630550a9378a6))
* **http:** guard against null user in MessagesController ([3f6cad9](https://github.com/nextcloud/mail/commit/3f6cad922120259cc9039ef4697f26550028b5a8))
* **http:** prevent NPE by non-null controller parameters ([8ab9849](https://github.com/nextcloud/mail/commit/8ab9849f929f38b2e8ca2bfc041e13d99b9bb9a7))
* Ignore attachments without a name ([caba948](https://github.com/nextcloud/mail/commit/caba948c62f21f5dbf3eb0673e8331e5813faadd))
* **imap:** avoid expanding UID ranges ([8af9849](https://github.com/nextcloud/mail/commit/8af9849d362260d03a7a68de928fef73b0f84017))
* **IMAP:** don't add whitespaces to drafts ([d8b4a85](https://github.com/nextcloud/mail/commit/d8b4a859e7784b80906fc3e3686a8d5415128576))
* **imap:** Handle unselectable mailboxe ([86d5fee](https://github.com/nextcloud/mail/commit/86d5feef879187f473df613490c0e10126e8137b))
* **imap:** log details of the sync to debug OOMs ([432ec82](https://github.com/nextcloud/mail/commit/432ec829f94d0bf11214191c8b1f0ad9e4897851))
* **imap:** log more sync details ([b9ff2d0](https://github.com/nextcloud/mail/commit/b9ff2d03bd1356e32c7cf7f1d02fca22b7cd0199))
* **imap:** log partial sync criteria ([88eccd0](https://github.com/nextcloud/mail/commit/88eccd09404da76485e1284375f257b2bf57f965))
* **imap:** prevent null HIGHESTMODSEQ after initial sync ([7980d9e](https://github.com/nextcloud/mail/commit/7980d9e4015c894c4c5a7215546e7c61f5abe1c3))
* Invalid cache lookup for emails without attachment ([a76426e](https://github.com/nextcloud/mail/commit/a76426e2fb37bb315850e690f979955aaa39d3c5))
* **js:** reset envelope lists to object, not array ([5d96714](https://github.com/nextcloud/mail/commit/5d967141f8cacc8a138f14ca23a7a13346039072))
* Keep raw message on smtp/mime failure ([58c860e](https://github.com/nextcloud/mail/commit/58c860ed4a6e1b357028c50828a27347addccde7))
* **l10n:** Update translations from Transifex ([64f21c6](https://github.com/nextcloud/mail/commit/64f21c6065987059fcd23f4d049eee318988a4f5))
* **l10n:** Update translations from Transifex ([0c3ccf1](https://github.com/nextcloud/mail/commit/0c3ccf171784d88bfffabdfc2b74b9a5832fe730))
* **l10n:** Update translations from Transifex ([b07f5a9](https://github.com/nextcloud/mail/commit/b07f5a9912795352155a9a3db07b52de7c692bd4))
* **l10n:** Update translations from Transifex ([929b01c](https://github.com/nextcloud/mail/commit/929b01c6841913040f9ddd0c8d85d7dea1cf53e7))
* **l10n:** Update translations from Transifex ([9d799da](https://github.com/nextcloud/mail/commit/9d799da288e845db089d69fc714f12d2d75c8fcc))
* **l10n:** Update translations from Transifex ([0fc8509](https://github.com/nextcloud/mail/commit/0fc85095b70bff9334edcba38641cbf17deb7f7a))
* **l10n:** Update translations from Transifex ([41b55e1](https://github.com/nextcloud/mail/commit/41b55e17969ce101b6ec8489ef4924a82cffd4a8))
* **l10n:** Update translations from Transifex ([ca874d6](https://github.com/nextcloud/mail/commit/ca874d68a5964c7177506341865bb69d2387a4d3))
* **l10n:** Update translations from Transifex ([361fcf7](https://github.com/nextcloud/mail/commit/361fcf755babcd8c25c65aa3eff6fa333e44f2b1))
* **l10n:** Update translations from Transifex ([331d67a](https://github.com/nextcloud/mail/commit/331d67a1a288418a2bf70c23980e050682f4e733))
* **l10n:** Update translations from Transifex ([1335815](https://github.com/nextcloud/mail/commit/1335815a1de24f9f4494d0f8f75991f9c852e372))
* **l10n:** Update translations from Transifex ([31fe982](https://github.com/nextcloud/mail/commit/31fe982bce3533a2feaecce0f255aa2de7bf21b7))
* **l10n:** Update translations from Transifex ([7b57369](https://github.com/nextcloud/mail/commit/7b57369afb7f3bda596ea0e90eaf995f43490f78))
* **l10n:** Update translations from Transifex ([1e74c52](https://github.com/nextcloud/mail/commit/1e74c520a61df0854d05396a8fa803daa20b5362))
* **l10n:** Update translations from Transifex ([3ddace2](https://github.com/nextcloud/mail/commit/3ddace263b82dc7504ea7346d6156c7d2f4e7868))
* **l10n:** Update translations from Transifex ([1277bc8](https://github.com/nextcloud/mail/commit/1277bc892e45e34d78a2755bf7e3ed4dc59d0127))
* **l10n:** Update translations from Transifex ([4c93f30](https://github.com/nextcloud/mail/commit/4c93f307e36007340b32f80e75b753ea87cc4c07))
* **l10n:** Update translations from Transifex ([5db8d9a](https://github.com/nextcloud/mail/commit/5db8d9a72733c47019735044aaa6a2d1cc064a06))
* **l10n:** Update translations from Transifex ([14e87a1](https://github.com/nextcloud/mail/commit/14e87a15b56ba40daeef8ff328637a80e93afc95))
* **l10n:** Update translations from Transifex ([4211056](https://github.com/nextcloud/mail/commit/42110564979994a6fdbe8baefa2671640241acba))
* **l10n:** Update translations from Transifex ([0eef59d](https://github.com/nextcloud/mail/commit/0eef59d49324b1a79a7ef8b7fcb20b8ed13778f3))
* **l10n:** Update translations from Transifex ([6ce413b](https://github.com/nextcloud/mail/commit/6ce413bb6365d6b82b6d55a78160ea68b33d8359))
* **l10n:** Update translations from Transifex ([0f90f19](https://github.com/nextcloud/mail/commit/0f90f19d946e0cdf0430a5ab973754b630884c99))
* **l10n:** Update translations from Transifex ([5d1535d](https://github.com/nextcloud/mail/commit/5d1535d4a1d18cb658d69400a4c20822f553af2a))
* **l10n:** Update translations from Transifex ([693771f](https://github.com/nextcloud/mail/commit/693771fae8887724bc3337b2bdb0b5137ede3090))
* **l10n:** Update translations from Transifex ([2841421](https://github.com/nextcloud/mail/commit/28414219b5bc1b34c04a99d4623b986c7fd2514d))
* **l10n:** Update translations from Transifex ([0a746cf](https://github.com/nextcloud/mail/commit/0a746cfef45de9707a9b866a3d591666b781cecb))
* **l10n:** Update translations from Transifex ([4ee2065](https://github.com/nextcloud/mail/commit/4ee2065b1c16fdc3c2991eaeb16796f523ed1b11))
* **l10n:** Update translations from Transifex ([8027c52](https://github.com/nextcloud/mail/commit/8027c5244ab9f6f2dda5f15d703206699a5a2654))
* **l10n:** Update translations from Transifex ([8d84ac9](https://github.com/nextcloud/mail/commit/8d84ac90cc01dd50c0b02c36baf53829245eca31))
* **l10n:** Update translations from Transifex ([1c088bb](https://github.com/nextcloud/mail/commit/1c088bbe13525a5aca1540ce1ed1e387a45e8751))
* **l10n:** Update translations from Transifex ([3e6bc95](https://github.com/nextcloud/mail/commit/3e6bc95128afb3a00e570cba136814a5b681601b))
* **l10n:** Update translations from Transifex ([5d0df22](https://github.com/nextcloud/mail/commit/5d0df22ddfd0dbb5b35f702700e3d7e9741523f4))
* **l10n:** Update translations from Transifex ([ee2e98e](https://github.com/nextcloud/mail/commit/ee2e98e589c8e467aa15ececa50b80825e42582b))
* **l10n:** Update translations from Transifex ([d4b222a](https://github.com/nextcloud/mail/commit/d4b222ad37d39e08f92c19590792196049ec3725))
* **l10n:** Update translations from Transifex ([4301b55](https://github.com/nextcloud/mail/commit/4301b557c537da6a57bbe51df50c41e340017825))
* **l10n:** Update translations from Transifex ([ff4f00c](https://github.com/nextcloud/mail/commit/ff4f00c8d0e6e15af9d2b3a68df891bfbcf20089))
* **l10n:** Update translations from Transifex ([385edc0](https://github.com/nextcloud/mail/commit/385edc0e283226c295ebf10b20b79f2d35e5651f))
* **l10n:** Update translations from Transifex ([2dbc479](https://github.com/nextcloud/mail/commit/2dbc479359d9c2a6851f49fdc283a2f1b7f1b8e4))
* **l10n:** Update translations from Transifex ([35f1831](https://github.com/nextcloud/mail/commit/35f18314a61d61014f5f439aea66d255ad9db85d))
* **l10n:** Update translations from Transifex ([9a1d23f](https://github.com/nextcloud/mail/commit/9a1d23fcf3d6167bf84374bb34ea8562505aed62))
* **l10n:** Update translations from Transifex ([261dd36](https://github.com/nextcloud/mail/commit/261dd368c06fde0643a7e164ebf75587835fc062))
* **l10n:** Update translations from Transifex ([966bdf9](https://github.com/nextcloud/mail/commit/966bdf9a283cf9695d8b5580e7d174a18d63f355))
* **l10n:** Update translations from Transifex ([7a3f2b5](https://github.com/nextcloud/mail/commit/7a3f2b51a9e1dd41af78c8a3e364419c69373a3f))
* **l10n:** Update translations from Transifex ([de92421](https://github.com/nextcloud/mail/commit/de924212f802c351ef708890c7b6a677f6a98402))
* **l10n:** Update translations from Transifex ([4da1267](https://github.com/nextcloud/mail/commit/4da12670673bbde80c2f439702832d5947b8a238))
* **l10n:** Update translations from Transifex ([a8bf321](https://github.com/nextcloud/mail/commit/a8bf321975cff3a310edb7ca33338431631d34a5))
* **l10n:** Update translations from Transifex ([d387e38](https://github.com/nextcloud/mail/commit/d387e38620a26d00255627a1e52862a765b055a3))
* **l10n:** Update translations from Transifex ([7b77cf1](https://github.com/nextcloud/mail/commit/7b77cf1fd39e04d3f853c39be5e9862fe4351b5f))
* **l10n:** Update translations from Transifex ([100238a](https://github.com/nextcloud/mail/commit/100238a833bb77d2a3d9320630ab5027e2929e8c))
* **l10n:** Update translations from Transifex ([4d38cbf](https://github.com/nextcloud/mail/commit/4d38cbf8b5abd9d5dbfefc7a688e2ed33f0c63f1))
* **l10n:** Update translations from Transifex ([f6fcf2d](https://github.com/nextcloud/mail/commit/f6fcf2d9f529d5277d38bf6569f96e33f33628e7))
* **l10n:** Update translations from Transifex ([32536d3](https://github.com/nextcloud/mail/commit/32536d36512288317e8d28c7d2e0976664224d13))
* **l10n:** Update translations from Transifex ([3e37229](https://github.com/nextcloud/mail/commit/3e3722954b8966ce67d72c9a4692944b92d0be68))
* **l10n:** Update translations from Transifex ([3653082](https://github.com/nextcloud/mail/commit/36530829bc02816a2a7d29af03863049c8c7539c))
* **l10n:** Update translations from Transifex ([7ae6d85](https://github.com/nextcloud/mail/commit/7ae6d85fe7310e722dfbdb1162924d967243660f))
* **l10n:** Update translations from Transifex ([9efbb1a](https://github.com/nextcloud/mail/commit/9efbb1a53708b4147049beb17dd4efd95ec2066b))
* **l10n:** Update translations from Transifex ([e4fa916](https://github.com/nextcloud/mail/commit/e4fa916cfaec39d6205e192a2e3255269b204372))
* **l10n:** Update translations from Transifex ([671a425](https://github.com/nextcloud/mail/commit/671a425f9c1ecfc16540c127eb07eadb65ecb9e1))
* **l10n:** Update translations from Transifex ([d1a4df6](https://github.com/nextcloud/mail/commit/d1a4df62a8076c513ff042e2b407655fcc1f7cc7))
* **l10n:** Update translations from Transifex ([bf96880](https://github.com/nextcloud/mail/commit/bf96880672ff4a077e5994263d686826bc50c2b9))
* **l10n:** Update translations from Transifex ([f88feea](https://github.com/nextcloud/mail/commit/f88feea46903496a77ccc8842826008171f132e4))
* **l10n:** Update translations from Transifex ([5112079](https://github.com/nextcloud/mail/commit/511207976608f7b2382da25242b757c681b4cbfb))
* **l10n:** Update translations from Transifex ([a5e79e5](https://github.com/nextcloud/mail/commit/a5e79e5462bffd4cecdaff8152fe6beb0a6dca32))
* **MailTransmission:** Handle clients/servers picky about empty headers ([f60fd3b](https://github.com/nextcloud/mail/commit/f60fd3bc101d6d7090bf74d8ca83cff881135d15))
* make list rendering work on mobile ([fa921ec](https://github.com/nextcloud/mail/commit/fa921ecb68667dce91a001151a6f227690dbdfb3))
* Match default tag colors with Thunderbird ([c755afb](https://github.com/nextcloud/mail/commit/c755afbf288f3852886e096c6a0d11cff3a5708f))
* **mention:** custom range for usernames and error handling ([eacc8b5](https://github.com/nextcloud/mail/commit/eacc8b5b5fc6bbe80c38621e0620585f7c5b8d9b))
* Normalize message IDs via RFC822 parser to handle malformed input ([d03c3f1](https://github.com/nextcloud/mail/commit/d03c3f1801c5d3bbb725426887e125b4983a78c3))
* **oauth:** do not force a Microsoft 365 consent ([23216da](https://github.com/nextcloud/mail/commit/23216da8f4e30f0e8a154d53eb2e2c232415236e))
* only showing classification check box in setup form ([9f6a675](https://github.com/nextcloud/mail/commit/9f6a675e44c992e6c51b956486e43f56a0a71f82))
* **outbox:** Skip messages with status error ([438419b](https://github.com/nextcloud/mail/commit/438419b8e069aa657dc587fb5d66119e30e4cae8))
* **OutOfOfficeForm:** datepicker overlapping with sidebar ([e92759d](https://github.com/nextcloud/mail/commit/e92759d6bdfb97596a8db09891bcdf475674df3a))
* Pass actual message body to dompurify ([82000ac](https://github.com/nextcloud/mail/commit/82000acaa53a954e36e31c1feec7038cda4c9991))
* Pass error message from response to error object ([1bd84f1](https://github.com/nextcloud/mail/commit/1bd84f1b15bf78c834e85e39d97ec9bc10e576b0))
* **phishing:** change header property accessor ([db47778](https://github.com/nextcloud/mail/commit/db47778e3af93b4a3d178a489b9c7b825680ffbb))
* **php:** avoid implicit throwable to string conversion ([c83ab66](https://github.com/nextcloud/mail/commit/c83ab6630837bc289b3e7c279800894f5db5ae63))
* **php:** harden return-false-on-error type function result handling ([4dfc60e](https://github.com/nextcloud/mail/commit/4dfc60ea15c4adf72523c5528e72212674499d0d))
* **php:** refactor int/float conversions ([029d589](https://github.com/nextcloud/mail/commit/029d589d06c0303823955b927249cbf27d1be729))
* **php:** throw on json encode errors ([d501d21](https://github.com/nextcloud/mail/commit/d501d210f2c992ee30d7160d6c0cfe6ec88f3e9e))
* **php:** use type-safe string concatenation ([c8b3c1b](https://github.com/nextcloud/mail/commit/c8b3c1bdc18c03b38f7d14b00942857d256d15e1))
* **provisioning:** Do not provision users without access to mail app ([0c8864c](https://github.com/nextcloud/mail/commit/0c8864cf6f4adc765424ae237294d6c2ef4b68c0))
* quick search filters ([fd59d5f](https://github.com/nextcloud/mail/commit/fd59d5f70c2066c33336fcd043a874c60d35fcdd))
* Remove call to deprecated allowEvalScript ([77e7e3f](https://github.com/nextcloud/mail/commit/77e7e3fb89f5cc4a3e74768d9f96a282f4773eb1))
* Remove unused proxy redirect route ([32a6d46](https://github.com/nextcloud/mail/commit/32a6d46999c4e50afc45c578997b7aada3e2e297))
* Replace array with weakmap so lookup is O(1) instead of O(n^2) ([580fad6](https://github.com/nextcloud/mail/commit/580fad6f3a1668587aec2ffc32c55a0e1fb3a151))
* replace deprecated and removed OC\Server getters ([e157960](https://github.com/nextcloud/mail/commit/e157960f0d88ba82a51820c8d40a88755d429afe))
* set createdAt timestamp for local attachments ([29f84a6](https://github.com/nextcloud/mail/commit/29f84a604cdc49a476759fbfe35c61eef5537470))
* show indication that transaltion modal uses AI ([b1843d5](https://github.com/nextcloud/mail/commit/b1843d5b35e8f43a46c001470341cdb85d812964))
* show loading inidcator when searching messages ([89a2c5a](https://github.com/nextcloud/mail/commit/89a2c5a9a55b8f96242663065ce57a73b1c6b240))
* Skip iconv without a charset ([d28e6ce](https://github.com/nextcloud/mail/commit/d28e6ceff0589ddf2c53c817866e40982b03fd58))
* Skip link check for empty message ([4c7db57](https://github.com/nextcloud/mail/commit/4c7db57b2e0624c2036b1fa30eef49057ba9ad55))
* **smime:** parse email addresses from Subject Alternative Names ([#12486](https://github.com/nextcloud/mail/issues/12486)) ([b3d7c9a](https://github.com/nextcloud/mail/commit/b3d7c9a1374688b4536c9ea4ba91f4f00383c24c)), closes [nextcloud/mail#11738](https://github.com/nextcloud/mail/issues/11738)
* **textblocks:** guard removal of non existing text block ([89df2c7](https://github.com/nextcloud/mail/commit/89df2c7a88bebab3d34147c056cb267f557b7522))
* thread scrolling position ([7d4f1be](https://github.com/nextcloud/mail/commit/7d4f1be591dec2af5bacb0920ae145c0b3b3ae9c))
* **Thread:** title printing ([e9d8f77](https://github.com/nextcloud/mail/commit/e9d8f7718dcfbd18abe679693739117a43d3e063))
* **ui:** add missing @ to provisioning user ([cb11601](https://github.com/nextcloud/mail/commit/cb116018411a912c24738b362e731587a1dda3fc))
* **ui:** fix paragraph end tag ([9d9a69f](https://github.com/nextcloud/mail/commit/9d9a69fb8160671c5a77720f52e77ce4b2d493fc))
* **ui:** Handle focus trap through provide / inject ([197e25a](https://github.com/nextcloud/mail/commit/197e25ab54f621a17e2c48fb45b5f0b215203450))
* unlock mailboxes after OOM ([789c7d0](https://github.com/nextcloud/mail/commit/789c7d04fc939b455ab395f968188676dcee6179))
* use HMAC for proxied HTML iframe content ([b346f0b](https://github.com/nextcloud/mail/commit/b346f0bfa09a096c66fe1e020e57808edb736eb2))


### Features

* add ai hint for smart replys ([89c2fd6](https://github.com/nextcloud/mail/commit/89c2fd66a98371786219b3a9d1a8e5522e1d7263))
* add rtl/ltr buttons to ckeditor toolbar ([4ac9c06](https://github.com/nextcloud/mail/commit/4ac9c063b52bb68be62eee54b567af6a98d755d7))
* **deeplink:** implement message-id search and routing ([54ce486](https://github.com/nextcloud/mail/commit/54ce4865420afeedbb6cefa5bbfe8b87f163bb26))
* improve follow up and PI ML note ([c952761](https://github.com/nextcloud/mail/commit/c952761657e420795745cb7879b86b62edf12985))


### Performance Improvements

* **imap:** reuse existing IMAP client/connection for mailbox sync ([08c5031](https://github.com/nextcloud/mail/commit/08c5031ac8ef83987c36cdebd9b12f35fdd3473c))



# [5.7.0-rc.1](https://github.com/nextcloud/mail/compare/v5.7.0-beta.4...v5.7.0-rc.1) (2026-01-29)


### Bug Fixes

* action items icons on compact mode ([8b090ba](https://github.com/nextcloud/mail/commit/8b090ba2a827c47e3ffad4255b854b43e9e61b10))
* **composer:** drop envelope from store when saving a draft ([a8db9ae](https://github.com/nextcloud/mail/commit/a8db9ae14e5d33c3f80ec2399b485f589fcb1dbf))
* **deps:** bump @nextcloud/paths from 2.4.0 to v3 ([a511f5b](https://github.com/nextcloud/mail/commit/a511f5b9bfc172b91296d416ccc3b22f95d7fa2e))
* **deps:** bump core-js from 3.47.0 to ^3.48.0 ([806b9a3](https://github.com/nextcloud/mail/commit/806b9a33b0fe9d1dd5522213cd0468eae5c8fd70))
* **deps:** bump lodash from 4.17.23 to ^4.17.23 ([a1619ba](https://github.com/nextcloud/mail/commit/a1619ba3263647bc641f174c80f167699caf2337))
* **deps:** bump PHPUnit to v9.6.33 ([d4e419e](https://github.com/nextcloud/mail/commit/d4e419e5a4f2058c892aaf406ae2ddf83e8cdb74))
* **l10n:** Update translations from Transifex ([1d14470](https://github.com/nextcloud/mail/commit/1d1447052df63ee7e1bb98ecfdc857dfe56dfae0))
* **l10n:** Update translations from Transifex ([5dc7d62](https://github.com/nextcloud/mail/commit/5dc7d626fd1e2301c08e52958833f53920371667))
* **ui:** render HTML body error responses as blank pages ([a391aba](https://github.com/nextcloud/mail/commit/a391abad9560135bf159093371e432f7fc125b34))


### Performance Improvements

* **sync:** Reuse existing sync token ([cf8137a](https://github.com/nextcloud/mail/commit/cf8137a18d474fac99aa98e569374b8ed526a647))



# [5.7.0-beta.4](https://github.com/nextcloud/mail/compare/v5.7.0-beta.3...v5.7.0-beta.4) (2026-01-27)


### Bug Fixes

* **admin-settings:** bring back the setting to disable classification by default ([2eb9f0c](https://github.com/nextcloud/mail/commit/2eb9f0c07d2e1f9b6e55e5d41d3d64b6d7268c62))
* catch invalid URL exception in the HTML image proxy ([1767db6](https://github.com/nextcloud/mail/commit/1767db684ae4ee37c1ae7529c107e57798cdcc0d))
* **classification:** log if classification was executed or skipped ([172b477](https://github.com/nextcloud/mail/commit/172b4779d55497f6c9a737681c04b810e960695b))
* **deps:** bump @nextcloud/paths from 2.3.0 to ^2.4.0 ([#12286](https://github.com/nextcloud/mail/issues/12286)) ([ea43460](https://github.com/nextcloud/mail/commit/ea4346049b1b8bd899042c4861132d2fb712c697))
* **deps:** bump @nextcloud/vue from 8.35.0 to ^8.35.3 ([98b9403](https://github.com/nextcloud/mail/commit/98b9403ce9b847a772c17e8d4a7d292f813cd2e0))
* **deps:** bump lodash from 4.17.21 to v4.17.23 ([#12291](https://github.com/nextcloud/mail/issues/12291)) ([4d43742](https://github.com/nextcloud/mail/commit/4d4374223962d43b72e608d2298232e9ed86c1de))
* **imap:** Add support for mail services that enforce a client id ([0f64a8b](https://github.com/nextcloud/mail/commit/0f64a8bc7a4a01704837310a1296c6573a8f0668))
* **imap:** Send ID only when capability is announced ([820e7e3](https://github.com/nextcloud/mail/commit/820e7e37ec53b338342a535b1427cd71f15d2301))
* **l10n:** Update translations from Transifex ([f162d15](https://github.com/nextcloud/mail/commit/f162d15efebd9db5fe2053a3f7334eb4a3836d19))
* **l10n:** Update translations from Transifex ([b937da1](https://github.com/nextcloud/mail/commit/b937da1081e1260d107c9c2e29f085bd87e987da))
* **l10n:** Update translations from Transifex ([b8e73c8](https://github.com/nextcloud/mail/commit/b8e73c87c3abeb519a7d2626a13db5f2a75cb702))
* **l10n:** Update translations from Transifex ([85ec54f](https://github.com/nextcloud/mail/commit/85ec54f6e6f0650e64fe47736ced5f8f893742e5))
* **l10n:** Update translations from Transifex ([8bccd39](https://github.com/nextcloud/mail/commit/8bccd397f9bb495eb729725b8e17e580a98036c0))
* **l10n:** Update translations from Transifex ([b12a513](https://github.com/nextcloud/mail/commit/b12a5138244fff0179f49d2edd356ff4b68a2a77))
* **l10n:** Update translations from Transifex ([01442f4](https://github.com/nextcloud/mail/commit/01442f49b764fbb4da3821295b0e7591d9e524c0))
* **l10n:** Update translations from Transifex ([decb02c](https://github.com/nextcloud/mail/commit/decb02c680d7fad30aabdc5e8febd322c28f0946))
* **MessageMapper:** Use message headers as fallback when processing MIME content ([7efe164](https://github.com/nextcloud/mail/commit/7efe1640c4d4d6bcabe5ffdd3ce24b66aa62f8b7))
* **phishing:** compare links using lowercase ([2d437a9](https://github.com/nextcloud/mail/commit/2d437a9e1b71e674cc8bf1980995c485cc1de18b))
* retrieve classification preference ([5eabb5e](https://github.com/nextcloud/mail/commit/5eabb5efd13e6370592cdad4c05894b97d9f3bf4))
* **settings:** dont show acknowledgements twice ([b30d10e](https://github.com/nextcloud/mail/commit/b30d10e68f82803f1a86d1531edccd7e552a29d2))
* **smtp:** log SMTP error code ([bd3a68e](https://github.com/nextcloud/mail/commit/bd3a68e78d71a6a60ca01f29ba34bd925fc65dbe))
* **text-block:** revive sharing ([c76cea9](https://github.com/nextcloud/mail/commit/c76cea9f0a75e65a1d2a11fa28d0cfdbbe09c18d))


### Features

* add context chat provider ([#11150](https://github.com/nextcloud/mail/issues/11150)) ([0b4c310](https://github.com/nextcloud/mail/commit/0b4c3106943442ff95e272fdf9e668b7952c4859))
* **deps:** add Nextcloud 34 support, remove 31 (EOL) ([4059a84](https://github.com/nextcloud/mail/commit/4059a84cfe3e6bc43a5fd1cd4ce0ba0a81b500bd))



# [5.7.0-beta.3](https://github.com/nextcloud/mail/compare/v5.7.0-beta.2...v5.7.0-beta.3) (2026-01-19)


### Bug Fixes

* **l10n:** Update translations from Transifex ([a0302e7](https://github.com/nextcloud/mail/commit/a0302e7292c0a003311bc0ae13c93fdc66477034))
* **l10n:** Update translations from Transifex ([301879c](https://github.com/nextcloud/mail/commit/301879cccc134ccdf0b57968264eba5b9e6af3d3))
* **l10n:** Update translations from Transifex ([eb08d2d](https://github.com/nextcloud/mail/commit/eb08d2d6b8b46021982ed6d3eccfc95b45a2373a))


### Features

* automated appointment creation ([4fe0325](https://github.com/nextcloud/mail/commit/4fe03253203db6c3481e1fb5611b2291f2ac6476))



# [5.7.0-beta.2](https://github.com/nextcloud/mail/compare/v5.7.0-beta.1...v5.7.0-beta.2) (2026-01-16)


### Bug Fixes

* **ColorPicker:** Use v-model for injecting selected color to color picker ([eee627a](https://github.com/nextcloud/mail/commit/eee627a613a3c3884af4ebc19f23d15ba5c4b1a4))
* **DKIMValidator:** Add patch from upstream against broken canonical handling ([ddb30a9](https://github.com/nextcloud/mail/commit/ddb30a95fe8f106c2abebb323bc5c13bacfc0e0f))
* ensure drafts folder exists ([c01706f](https://github.com/nextcloud/mail/commit/c01706f6dea5f3acd5ebfb5859026c4110a4a653))
* Fix incorrect tag for MDN sent and hide junk flag used by Thunderbird ([5eb1709](https://github.com/nextcloud/mail/commit/5eb1709f405175c28060a0f85f1f8fedcfa8c45d))
* **l10n:** Update translations from Transifex ([5e479aa](https://github.com/nextcloud/mail/commit/5e479aa5c3403ef8fa020236da9e0af81683eae1))
* **l10n:** Update translations from Transifex ([e3d87b7](https://github.com/nextcloud/mail/commit/e3d87b737b08b0af46266bb5429ed8f3a18d9d7f))
* **l10n:** Update translations from Transifex ([7f7046e](https://github.com/nextcloud/mail/commit/7f7046e664c2abccf59a77d51708b78792302ec1))
* **l10n:** Update translations from Transifex ([3ec8cc7](https://github.com/nextcloud/mail/commit/3ec8cc741ca13b7f84de80f659ad1698f318d029))
* **l10n:** Update translations from Transifex ([77fad89](https://github.com/nextcloud/mail/commit/77fad89b78dd4175557d7f0a6880db3b474d73fd))
* **l10n:** Update translations from Transifex ([69c30ee](https://github.com/nextcloud/mail/commit/69c30ee6ed066f30cdb3dfc6043eb86cb0d3026c))
* **mail-settings:** avoid duplicate api calls ([d43846f](https://github.com/nextcloud/mail/commit/d43846f3f39a1d4232dccb3c81953bd747d11e28))
* outbox icon opacity ([8697eb7](https://github.com/nextcloud/mail/commit/8697eb72f1835a0c110ad0c0ccfef85c043f1ead))
* **OutOfOfficeParser:** Exclude newsletters and mailing lists from auto responder ([4dd3824](https://github.com/nextcloud/mail/commit/4dd382487bc50b84076dace4c45b2a3c2f73b7c3))
* revive mentioning in composer ([2658a3b](https://github.com/nextcloud/mail/commit/2658a3bbdaf4ebd6828493193fff8856ec058455))
* safe-guard limit argument ([bd856c0](https://github.com/nextcloud/mail/commit/bd856c0f261df1fd8f73d1952cbeb5773fad0d8a))


### Features

* **deps:** add PHP8.5 support ([0cab661](https://github.com/nextcloud/mail/commit/0cab6615ab3575264fe5ad01622be13f40216e10))
* list attachements ([7cb3b70](https://github.com/nextcloud/mail/commit/7cb3b70922d8ad9f0ab39388d0c5280aa7245b0c))
* provide attachement names for messages ([aebeb8d](https://github.com/nextcloud/mail/commit/aebeb8de6c62a7a89f78247b5539d48ee6213d61))



# [5.7.0-beta.1](https://github.com/nextcloud/mail/compare/v5.6.0-rc.1...v5.7.0-beta.1) (2026-01-09)


### Bug Fixes

* add Opt-out classification settings to account settings and setup ([773e9fd](https://github.com/nextcloud/mail/commit/773e9fda4ae667c7be730093f3b2b05f23e67936))
* **auth:** show more specific error for denied authentication ([9887471](https://github.com/nextcloud/mail/commit/9887471c972f99103f18f8bd85ac945045886a33))
* **database:** Add foreign key to *_mailbox_id fields in mail_accounts table ([d6e5430](https://github.com/nextcloud/mail/commit/d6e5430211bb0c70b047ef6eb6709f35a1692509))
* **deps:** bump @nextcloud/dialogs from 6.4.1 to ^6.4.1 ([ea96397](https://github.com/nextcloud/mail/commit/ea96397ffc21590dacf241ff96a27507bd6d4160))
* **deps:** bump @nextcloud/dialogs from 6.4.1 to ^6.4.2 ([#12194](https://github.com/nextcloud/mail/issues/12194)) ([e0bde6a](https://github.com/nextcloud/mail/commit/e0bde6a0df760b82906631a0b172e6da4083c23d))
* **deps:** bump @nextcloud/files from 3.12.0 to ^3.12.2 ([#12180](https://github.com/nextcloud/mail/issues/12180)) ([2d31d47](https://github.com/nextcloud/mail/commit/2d31d47ef1b4977a0fc3a12465b310412aeb1231))
* **deps:** bump @nextcloud/l10n from 3.4.0 to ^3.4.1 ([#12054](https://github.com/nextcloud/mail/issues/12054)) ([9204207](https://github.com/nextcloud/mail/commit/92042075da02b2eb0cd104132f7e456353b4638d))
* **deps:** bump @nextcloud/logger from 3.0.2 to ^3.0.3 ([#12181](https://github.com/nextcloud/mail/issues/12181)) ([a2cc94f](https://github.com/nextcloud/mail/commit/a2cc94fbf3df4b9acbb1151c2ef817a8236f4b1f))
* **deps:** bump @nextcloud/paths from 2.2.1 to ^2.3.0 ([d79f091](https://github.com/nextcloud/mail/commit/d79f091deed13cc59551431faeaae31ad9667e98))
* **deps:** bump @nextcloud/router from 3.0.1 to ^3.1.0 ([fecbbd4](https://github.com/nextcloud/mail/commit/fecbbd42eacbdb920e4e14f054474688bd211eca))
* **deps:** bump bamarni/composer-bin-plugin from 1.8.2 to ^1.8.3 ([#12083](https://github.com/nextcloud/mail/issues/12083)) ([d768ec2](https://github.com/nextcloud/mail/commit/d768ec2e6fd19fc3164d304c41f3ffdd69f1c45c))
* **deps:** bump core-js from 3.45.1 to ^3.47.0 ([10cb94d](https://github.com/nextcloud/mail/commit/10cb94d3abfe5fd61087c5a5fe76c5e469eb31ab))
* **deps:** bump dompurify from 3.3.0 to ^3.3.1 ([#12153](https://github.com/nextcloud/mail/issues/12153)) ([8414b45](https://github.com/nextcloud/mail/commit/8414b459171e748b0bda9707c083dc4d457b8610))
* **deps:** bump ezyang/htmlpurifier from 4.18.0 to v4.19.0 ([490c501](https://github.com/nextcloud/mail/commit/490c501838ea78db143064557b599a9d9b377a0d))
* **deps:** bump nextcloud/openapi-extractor from 1.8.6 to ^1.8.7 ([4ad219b](https://github.com/nextcloud/mail/commit/4ad219b224b20649ea2da3b288078a3fdba276ef))
* **deps:** bump node-forge from 1.3.1 to ^1.3.2 ([#12084](https://github.com/nextcloud/mail/issues/12084)) ([1076149](https://github.com/nextcloud/mail/commit/1076149f447356f0d8256f8011e73a66bde45e76))
* **deps:** bump node-forge from 1.3.2 to ^1.3.3 ([#12201](https://github.com/nextcloud/mail/issues/12201)) ([bf00dc9](https://github.com/nextcloud/mail/commit/bf00dc96b2486c6f1c74406f8f323306c420726e))
* **deps:** bump ramda from 0.31.3 to ^0.32.0 ([99e93d3](https://github.com/nextcloud/mail/commit/99e93d350bb2ac7fb77b487ac7fcfc6a2923ba6d))
* **deps:** bump stylelint from 16.25.0 to ^16.26.1 ([6f16930](https://github.com/nextcloud/mail/commit/6f16930cf5fef0ad4ee8747e186de58326000d80))
* **deps:** Fix npm audit ([ba1c955](https://github.com/nextcloud/mail/commit/ba1c9555e04c9acc7f9b75ad9914062b16ef81ac))
* **deps:** Fix npm audit ([94220b5](https://github.com/nextcloud/mail/commit/94220b5a296c07c0b1a5035685671e5fb34531c7))
* **dns:** Update public suffix list ([8629a40](https://github.com/nextcloud/mail/commit/8629a403aa29dfad58955c07ac7575e86fb97dde))
* **envelope:** apply read/unread for whole thread ([04141fb](https://github.com/nextcloud/mail/commit/04141fb8cb75893d93a4ab144e6c50acba78fc35))
* handle imip failures properly ([3a200ac](https://github.com/nextcloud/mail/commit/3a200ac432e3a8d85eafa93b01f0b2d4ab1b3080))
* **imap:** cache message body ([9d02d5a](https://github.com/nextcloud/mail/commit/9d02d5ab90fdcf2c9fd2e09a3a3e7547b74227c3))
* **l10n:** Update translations from Transifex ([42b9b4d](https://github.com/nextcloud/mail/commit/42b9b4d9bf4c798930bb2714f546aac39c87c2b1))
* **l10n:** Update translations from Transifex ([ed559d1](https://github.com/nextcloud/mail/commit/ed559d1e80ad7745eeaa1fa7eabf715b96594403))
* **l10n:** Update translations from Transifex ([addd0f4](https://github.com/nextcloud/mail/commit/addd0f430807e08befd63f327857c33a379702e1))
* **l10n:** Update translations from Transifex ([fb376e5](https://github.com/nextcloud/mail/commit/fb376e51cb9437c9621e6fca3287d5983e8ac00f))
* **l10n:** Update translations from Transifex ([83c7bc8](https://github.com/nextcloud/mail/commit/83c7bc8f05ad4d4fc37e9d49a9aaf37e07c9f0fd))
* **l10n:** Update translations from Transifex ([1003f6c](https://github.com/nextcloud/mail/commit/1003f6c59a6377c247f7ddcc1dff0a65120389c6))
* **l10n:** Update translations from Transifex ([2dd51c8](https://github.com/nextcloud/mail/commit/2dd51c8bb9670998eb0ef5114ecdb0811ae17ab7))
* **l10n:** Update translations from Transifex ([4d25ae4](https://github.com/nextcloud/mail/commit/4d25ae4430bf9278283d2f10007e5d8ea8f4a36f))
* **l10n:** Update translations from Transifex ([6de0c2a](https://github.com/nextcloud/mail/commit/6de0c2a0df34804c008308cb2c7b490376f650d0))
* **l10n:** Update translations from Transifex ([7f70324](https://github.com/nextcloud/mail/commit/7f70324ab39a463b09b5fbb96083a8fd94e97f66))
* **l10n:** Update translations from Transifex ([8551ded](https://github.com/nextcloud/mail/commit/8551ded3ca1c3782404b2404bd5e21ec30ddedee))
* **l10n:** Update translations from Transifex ([d1f55af](https://github.com/nextcloud/mail/commit/d1f55af88b2375550165db7edc0fbcab31c310a4))
* **l10n:** Update translations from Transifex ([a6ea034](https://github.com/nextcloud/mail/commit/a6ea0343b0badc571c3d29d2a4efb31ef8bb05dc))
* **l10n:** Update translations from Transifex ([a3416c7](https://github.com/nextcloud/mail/commit/a3416c7815ab1bb9947119d9a354bf3f4ad90860))
* **l10n:** Update translations from Transifex ([d3e93a1](https://github.com/nextcloud/mail/commit/d3e93a1ced32dee98d09aa2e6ba7bddc3b369910))
* **l10n:** Update translations from Transifex ([0ce95b3](https://github.com/nextcloud/mail/commit/0ce95b38c98ef7f3d6907e15862b71a1b5bfab2d))
* **l10n:** Update translations from Transifex ([c771327](https://github.com/nextcloud/mail/commit/c7713273832adc78c0af6a00dbe6be80f01846f6))
* **l10n:** Update translations from Transifex ([172f154](https://github.com/nextcloud/mail/commit/172f15485357e8602e2dfa5277baa26aaabe8455))
* **l10n:** Update translations from Transifex ([b5a785c](https://github.com/nextcloud/mail/commit/b5a785c4e128a82181f200d72c0298e6bd8879e3))
* **l10n:** Update translations from Transifex ([c37fc3e](https://github.com/nextcloud/mail/commit/c37fc3eab5db926794d33e19a7bd9ea21a55a0fa))
* **l10n:** Update translations from Transifex ([dbafedc](https://github.com/nextcloud/mail/commit/dbafedc1533cb2c24f6b3638fd635ba6824c392b))
* **l10n:** Update translations from Transifex ([dd44f8b](https://github.com/nextcloud/mail/commit/dd44f8bc4babdcfb171fc34b8a0b8d667e7c1031))
* **l10n:** Update translations from Transifex ([26c72b0](https://github.com/nextcloud/mail/commit/26c72b0ba59f8d6e1bbde63a71cbf223466e5744))
* **l10n:** Update translations from Transifex ([55eda0d](https://github.com/nextcloud/mail/commit/55eda0de06adce44f751f545bd02bbed3dfbe064))
* **l10n:** Update translations from Transifex ([d3a945b](https://github.com/nextcloud/mail/commit/d3a945b2634924e2af5cc0e774d13719d9755484))
* **l10n:** Update translations from Transifex ([76b9c96](https://github.com/nextcloud/mail/commit/76b9c966e0dec4cc2efb12be3a30483d56632d3a))
* **l10n:** Update translations from Transifex ([76688a4](https://github.com/nextcloud/mail/commit/76688a4e62240200c84755a191358f437bf042b6))
* **l10n:** Update translations from Transifex ([4eb03df](https://github.com/nextcloud/mail/commit/4eb03df9d408e24f6c168eebfdfb8f10469d4b62))
* **l10n:** Update translations from Transifex ([7365ec4](https://github.com/nextcloud/mail/commit/7365ec43d8fbc1d72f1ca502a57916afe2a3e2aa))
* **l10n:** Update translations from Transifex ([11779b5](https://github.com/nextcloud/mail/commit/11779b5623c5aa566e42c7bb6faa50f57eaefcb3))
* **l10n:** Update translations from Transifex ([7836ba5](https://github.com/nextcloud/mail/commit/7836ba59530d27a1836ab8fdedcd9bb71d60deb2))
* **l10n:** Update translations from Transifex ([333fa26](https://github.com/nextcloud/mail/commit/333fa26765abcda6c2fa957e9cbbeb6314051cd2))
* **l10n:** Update translations from Transifex ([7bed24d](https://github.com/nextcloud/mail/commit/7bed24d426cf5fa35456f5d14375758a84c5e780))
* **l10n:** Update translations from Transifex ([770b95a](https://github.com/nextcloud/mail/commit/770b95a67ef91a35e439c74ce361219bf0afd543))
* **l10n:** Update translations from Transifex ([2a8d58b](https://github.com/nextcloud/mail/commit/2a8d58be6f25064dbe8a7ac4bbbc689af6aef267))
* **l10n:** Update translations from Transifex ([1fbba54](https://github.com/nextcloud/mail/commit/1fbba545b28dace804e98eeb5418cd8508e070d1))
* **l10n:** Update translations from Transifex ([2f6b08c](https://github.com/nextcloud/mail/commit/2f6b08ced35c3c103fdf20f9f127146f2d93cd95))
* **l10n:** Update translations from Transifex ([27deb8e](https://github.com/nextcloud/mail/commit/27deb8ed2738a002736333535e88232e95d03481))
* lost line breaks ([056e1cf](https://github.com/nextcloud/mail/commit/056e1cf6ba1116b47b60fd45d84bf75209c59f59))
* **mailto:** populate body from mailto ([6e66374](https://github.com/nextcloud/mail/commit/6e663740308588aeefc6bc7db90d1ef24ba7cafd))
* **NavigationMailbox:** reword ([8bd6dd8](https://github.com/nextcloud/mail/commit/8bd6dd804864cd2af42e76cff87f89b614a65a46))
* **NewMessageModal:** remove null focus trap selectors ([0412d17](https://github.com/nextcloud/mail/commit/0412d17db83afb84b6a104c3c85de93cdbd60623))
* **oauth:** close popup window in parent window ([1fdf307](https://github.com/nextcloud/mail/commit/1fdf307f4755ef43aedde1263c46d187b2995d5c))
* search input field doesnt extend properly ([2581870](https://github.com/nextcloud/mail/commit/2581870a78cc5b7d3f6b3a5dbe2287e0302a75c1))
* **search:** apply correct search query when fetching envelopes ([4fe8329](https://github.com/nextcloud/mail/commit/4fe8329e1e2fee7be6853df3ddf98fe9fb2a6e3b))
* **Settings:** followup on redesign ([67dae9c](https://github.com/nextcloud/mail/commit/67dae9c9b70330ffe9742ab8660c3998423ef007))
* **setup:** allow setup with ms oauth and no password ([899f6f4](https://github.com/nextcloud/mail/commit/899f6f4d71ff39ac9d54212c2cb6b165a2d48bc0))
* **sieve:** allow system flags like seen ([226e2d3](https://github.com/nextcloud/mail/commit/226e2d35e10ee9183158b35fc8fd47f7c5dfeec6))
* **sieve:** ensure the stop action is always last ([e3d43c4](https://github.com/nextcloud/mail/commit/e3d43c4b9fb2339b45ee813fc8089e040930c582))
* **text-block:** preserve line breaks on plain text ([9d5d3a9](https://github.com/nextcloud/mail/commit/9d5d3a92f41100b76730837c39fece9a210e463e))
* **ui:** bind attr to popover trigger ([b17e04c](https://github.com/nextcloud/mail/commit/b17e04c217d32d4be97fc249c8d062f8d730368b))


### Features

* add sort favorites user preference ([b22afd4](https://github.com/nextcloud/mail/commit/b22afd4a18a99d4ea84b45e73d1a677b02a7744a))
* compact view for mail layouts ([7eb1ff0](https://github.com/nextcloud/mail/commit/7eb1ff092b27253583a29dfae9ab14a2cc07e677))
* imporove search filter buttons ([a21c29b](https://github.com/nextcloud/mail/commit/a21c29b423a16eec1aa3aa4d25de4a191065851e))
* improve the search filter shortcut buttons ([b0c3559](https://github.com/nextcloud/mail/commit/b0c355921a0fc8e31170a3314f28ffb4a22724de))
* make email wide on phone ([09ada44](https://github.com/nextcloud/mail/commit/09ada44d35871db527c902c14210fa2e8181b252))
* manually refresh folder list ([22c7181](https://github.com/nextcloud/mail/commit/22c71813ded17ab3ac26f3e3b993abce1fe9d729))
* **PhishingDetection:** Add support for the $Phishing IMAP flag ([6c01c8a](https://github.com/nextcloud/mail/commit/6c01c8a2db557231bdf8a84d4b921ab9e80871b1))
* pin favorites ([6718656](https://github.com/nextcloud/mail/commit/67186566f2f30025409a9948e0ae362ca3cd22f4))
* support user migration ([cc7c592](https://github.com/nextcloud/mail/commit/cc7c5926d3cba10009d86db6b1ff2bf5a8172b49))


### Performance Improvements

* **quick-actions:** eliminate dublicate api calld for each envelope ([71cccdf](https://github.com/nextcloud/mail/commit/71cccdfef182a4dfaaf4b14e5f17d0e042ac7870))



# [5.6.0-rc.1](https://github.com/nextcloud/mail/compare/v5.5.0-rc.1...v5.6.0-rc.1) (2025-11-18)


### Bug Fixes

* **AccountForm:** Allow localhost as valid email domain ([49cd198](https://github.com/nextcloud/mail/commit/49cd198e599eac4c2537efe07b19b56e272a48d1))
* add jsdom ([c3c31cb](https://github.com/nextcloud/mail/commit/c3c31cb36cfd8ba757d56e448c3abaaf164bca00))
* add the warning icon when account cannot connect ([ae2f15d](https://github.com/nextcloud/mail/commit/ae2f15d7720c0116e4f5e9a1486a617c56414947))
* **ai-integration:** get user language for message summary ([431e445](https://github.com/nextcloud/mail/commit/431e445b2808b4f04ac9019a57fe854667ad8242))
* align quick action settings button properly ([cd7bda7](https://github.com/nextcloud/mail/commit/cd7bda7ba70b3fcc459d73326de07bda26320c7a))
* allow reloading the INBOX favorites page ([3322b1d](https://github.com/nextcloud/mail/commit/3322b1dd5e8dac3163d23914046452ef0685485f))
* allow storing longer mailbox names ([9652e1a](https://github.com/nextcloud/mail/commit/9652e1a2e4be0d08ae1d6acb052e04c84a09e6e1))
* also await onToggleJunk ([d79ccf8](https://github.com/nextcloud/mail/commit/d79ccf8b5cde2c5deb88529d2871b52c224f9963))
* **AppSettingsMenu:** update text string in preparation for redesign ([66cce37](https://github.com/nextcloud/mail/commit/66cce37650fa93636e15922569ac2f4ae0e832fb))
* check email in recipient picker ([935c9a4](https://github.com/nextcloud/mail/commit/935c9a44e2b158771227369ffd683452b5c28f10))
* ckeditor color in darkmode ([50dce08](https://github.com/nextcloud/mail/commit/50dce0864c33946c3be8067275c69f4b80f728a1))
* ckeditor not loading when no translations are used ([c2b48bf](https://github.com/nextcloud/mail/commit/c2b48bf5f0d2e4236a913784bed170b83ca74a1a))
* **classification:** break large SQL IN queries into chunks ([61a1457](https://github.com/nextcloud/mail/commit/61a145766c933a2d29525088d785fda436df63e8))
* contrast fixes for some elements ([4b40509](https://github.com/nextcloud/mail/commit/4b405090af36bd35d9f9e892361fbb7eb7e73307))
* correct the default sort order value ([2486bf4](https://github.com/nextcloud/mail/commit/2486bf457b79b4f9521c09f6bd28da8969121876))
* **db:** clean-up old mailboxes account_id+name index ([e77008b](https://github.com/nextcloud/mail/commit/e77008b7468a1785fce59f68c40f41500a75234e))
* **db:** drop index on mail_mailboxes by columns instead of name ([068954f](https://github.com/nextcloud/mail/commit/068954fbbdd0b72bf55fa9c8c9588d0fa40a31e9))
* **deps:** bump @iframe-resizer/child from 5.5.5 to ^5.5.6 ([#11702](https://github.com/nextcloud/mail/issues/11702)) ([cef93a2](https://github.com/nextcloud/mail/commit/cef93a236a662c1268fdb7e33e28f93809e1abfb))
* **deps:** bump @iframe-resizer/child from 5.5.6 to ^5.5.7 ([#11732](https://github.com/nextcloud/mail/issues/11732)) ([6a2567a](https://github.com/nextcloud/mail/commit/6a2567a477019ad1c031c471dca0cfd225045f20))
* **deps:** bump @iframe-resizer/parent from 5.5.5 to ^5.5.7 ([#11733](https://github.com/nextcloud/mail/issues/11733)) ([9adc913](https://github.com/nextcloud/mail/commit/9adc91368153574b8a76cf35b8a0df1807125921))
* **deps:** bump @nextcloud/auth from 2.5.2 to ^2.5.3 ([#11894](https://github.com/nextcloud/mail/issues/11894)) ([3c3097c](https://github.com/nextcloud/mail/commit/3c3097c90e264c9d9b0dc621e89bdad5718c7f41))
* **deps:** bump @nextcloud/axios from 2.5.1 to ^2.5.2 ([#11827](https://github.com/nextcloud/mail/issues/11827)) ([4add112](https://github.com/nextcloud/mail/commit/4add1121fb19d87844848460d2f0742d296004f5))
* **deps:** bump @nextcloud/dialogs from 6.3.2 to ^6.3.2 ([#11834](https://github.com/nextcloud/mail/issues/11834)) ([8d3bba7](https://github.com/nextcloud/mail/commit/8d3bba7044a3580bf45946f425dd6b5b9e7c2aa5))
* **deps:** bump @nextcloud/sharing from 0.2.5 to ^0.3.0 ([feb565d](https://github.com/nextcloud/mail/commit/feb565d833b35f0ae82c434573e8a96aa43005dc))
* **deps:** bump @nextcloud/vue from 8.33.0 to ^8.33.0 ([cbce84e](https://github.com/nextcloud/mail/commit/cbce84e7f5926c1817f992c831f39f36f03497a0))
* **deps:** bump @nextcloud/vue to ^8.31.0 ([1104e90](https://github.com/nextcloud/mail/commit/1104e90832fc6f88a168ef09b266c0ef4dacc3a0))
* **deps:** bump @vue/babel-preset-app from 5.0.8 to ^5.0.9 ([#11842](https://github.com/nextcloud/mail/issues/11842)) ([84b8524](https://github.com/nextcloud/mail/commit/84b85248420a50c660657f061d3b44a50f9f743b))
* **deps:** bump core-js from 3.45.0 to ^3.45.1 ([#11849](https://github.com/nextcloud/mail/issues/11849)) ([a43410e](https://github.com/nextcloud/mail/commit/a43410e99bfe4787aaba6febba630f1a5c4b0cda))
* **deps:** bump dompurify from 3.2.6 to ^3.3.0 ([#11858](https://github.com/nextcloud/mail/issues/11858)) ([b913e68](https://github.com/nextcloud/mail/commit/b913e68d82390cd6c11a383339adbe902595361e))
* **deps:** bump nextcloud/openapi-extractor from 1.8.1 to ^1.8.6 ([#11978](https://github.com/nextcloud/mail/issues/11978)) ([0e1617b](https://github.com/nextcloud/mail/commit/0e1617bd1d49e88ee94a556c2a3f6ec8fb4ec292))
* **deps:** bump phpmailer/dkimvalidator from 0.3 to ^0.3.1 ([8648561](https://github.com/nextcloud/mail/commit/86485615579de92dbc16b3192fc622828a4c19b3))
* **deps:** bump rubix/ml from 2.5.2 to v2.5.3 ([#11872](https://github.com/nextcloud/mail/issues/11872)) ([5427895](https://github.com/nextcloud/mail/commit/5427895a664362b93805f98a1d71bbe56602cc0f))
* **deps:** bump stylelint from 16.23.1 to ^16.25.0 ([#11887](https://github.com/nextcloud/mail/issues/11887)) ([3159ca1](https://github.com/nextcloud/mail/commit/3159ca129b98d0c31a574b447ec47b2731952eeb))
* **deps:** drop Nextcloud 30 support (EOL) ([4c1b2e2](https://github.com/nextcloud/mail/commit/4c1b2e284673ae9985e14a9c84d68262077f8400))
* **deps:** Fix npm audit ([f841390](https://github.com/nextcloud/mail/commit/f8413906aae4bf3cc1eb602369db0e8b9ec0906a))
* **deps:** update @nextcloud/dialogs ([a6cd9ec](https://github.com/nextcloud/mail/commit/a6cd9ecbd8343832c3f90193968cd4e5abb8702f))
* **deps:** update axios ([f063106](https://github.com/nextcloud/mail/commit/f063106eb4116736214f9570d5d0689fb73cbdd8))
* **deps:** update axios ([f7d36de](https://github.com/nextcloud/mail/commit/f7d36de29d0764044a23a6f744d0849c513946fb))
* **deps:** update ckeditor to 45 (unified package) ([819c221](https://github.com/nextcloud/mail/commit/819c221524fb9550eee750f3f2863a80c6da4bc4))
* display tooltip correctly ([fb4ab1c](https://github.com/nextcloud/mail/commit/fb4ab1c629623b1369f4862f7d88ed520a5f36d8))
* **dns:** Update public suffix list ([9943f2a](https://github.com/nextcloud/mail/commit/9943f2aeb4e229999bf0fca0c739df5002bd5753))
* **dns:** Update public suffix list ([1f676bb](https://github.com/nextcloud/mail/commit/1f676bbfb99413b7006fc5ebb829d12f152e0d88))
* **dns:** Update public suffix list ([1db4751](https://github.com/nextcloud/mail/commit/1db4751c3b8ebe44b65ba501a42b88e3a7617273))
* **dns:** Update public suffix list ([9a92557](https://github.com/nextcloud/mail/commit/9a92557326a281d1991df72bf52698e6404c39a7))
* **emoji-picker:** ignore if first character is a space ([da0e2bc](https://github.com/nextcloud/mail/commit/da0e2bc922301fffa4bfaa8741f0288fb22bddde))
* **EnvelopeSkeleton:** text shifting on hover ([7561a7c](https://github.com/nextcloud/mail/commit/7561a7c8bb2760b8f85f15232c2d0db453878c4a))
* error in mounted hook ([0055669](https://github.com/nextcloud/mail/commit/0055669f84fd903370d3b502ebc9b8fb3bc9a9fc))
* external address color ([b476bb6](https://github.com/nextcloud/mail/commit/b476bb6828586c52b49c694ffdf56b8cc50b2e4e))
* flip email open and email icon in evelope actions ([fc59623](https://github.com/nextcloud/mail/commit/fc59623ed5998474b466dea0f8fb98e7593475d5))
* **i18n:** improve l10n strings ([#12004](https://github.com/nextcloud/mail/issues/12004)) ([a2c5043](https://github.com/nextcloud/mail/commit/a2c5043b15bdc02c9223a67a9e6c088cf4e382dc))
* **imap:** avoid Horde's LIST-STATUS optimization for STATUS ([da3b3fa](https://github.com/nextcloud/mail/commit/da3b3fa109d949a7e111b70fd683118ca604a7d2))
* **imap:** make mailbox status errors debuggable ([faa70d4](https://github.com/nextcloud/mail/commit/faa70d40d6489a686844710472b3b0745b3caf46))
* imip aliases and capitalization ([aebfa65](https://github.com/nextcloud/mail/commit/aebfa657b79bda16fb6020099a23ab405559fa1f))
* **l10n:** Update translations from Transifex ([6a71cc9](https://github.com/nextcloud/mail/commit/6a71cc923280a2dec8f9a27d0d5756e54f653d43))
* **l10n:** Update translations from Transifex ([4ed1117](https://github.com/nextcloud/mail/commit/4ed1117dc8dd934153f69ecf5ae05d465e98a28c))
* **l10n:** Update translations from Transifex ([cd0053f](https://github.com/nextcloud/mail/commit/cd0053f6e8eb1e14ee4410b49555d46fbab21144))
* **l10n:** Update translations from Transifex ([3706c56](https://github.com/nextcloud/mail/commit/3706c56db751841ea10ea5724f28fddd97d4a0de))
* **l10n:** Update translations from Transifex ([ce5372c](https://github.com/nextcloud/mail/commit/ce5372c14b742b62a444af5c0f057126a9b7fd92))
* **l10n:** Update translations from Transifex ([f36788d](https://github.com/nextcloud/mail/commit/f36788d0d7ee59b3911c81200f6a788c26a64c59))
* **l10n:** Update translations from Transifex ([4972130](https://github.com/nextcloud/mail/commit/49721300d8b6c7e8bfe500eac98bb8832f2f9dda))
* **l10n:** Update translations from Transifex ([33c0cd2](https://github.com/nextcloud/mail/commit/33c0cd26f19a919c78e2e9ecac9c2cd58c1b3ce5))
* **l10n:** Update translations from Transifex ([d5925f1](https://github.com/nextcloud/mail/commit/d5925f1196e3c33238b4f209a5c55badd1a5a9bb))
* **l10n:** Update translations from Transifex ([10a5069](https://github.com/nextcloud/mail/commit/10a5069f73f817cb0dff0a634b442639408d68b5))
* **l10n:** Update translations from Transifex ([585d834](https://github.com/nextcloud/mail/commit/585d8341ebc2da215201521be0d306e234aecf68))
* **l10n:** Update translations from Transifex ([170a047](https://github.com/nextcloud/mail/commit/170a0474eb3675045adf5904c3520e212fe15896))
* **l10n:** Update translations from Transifex ([14a58b3](https://github.com/nextcloud/mail/commit/14a58b3dcfb35acbb8acbe3844af43ef16c37b75))
* **l10n:** Update translations from Transifex ([922f463](https://github.com/nextcloud/mail/commit/922f463dea059458903632cc4cf2df4c361c2287))
* **l10n:** Update translations from Transifex ([3a7078f](https://github.com/nextcloud/mail/commit/3a7078ffefecab15e789802ece4e81479f3abd6b))
* **l10n:** Update translations from Transifex ([decd56d](https://github.com/nextcloud/mail/commit/decd56d201ee09bed9f49601d799e7fa6f00f34c))
* **l10n:** Update translations from Transifex ([75705fc](https://github.com/nextcloud/mail/commit/75705fc3b1eb966fcf8eb0554595dd1dbffa3835))
* **l10n:** Update translations from Transifex ([39ba202](https://github.com/nextcloud/mail/commit/39ba20204b4b36ef96ecdaaa439c5824c9c6b465))
* **l10n:** Update translations from Transifex ([e3b0fa8](https://github.com/nextcloud/mail/commit/e3b0fa801195720c00f4a5e1d3c68dde55a23407))
* **l10n:** Update translations from Transifex ([9d80c02](https://github.com/nextcloud/mail/commit/9d80c0282898167f34681d89e808933214c32a39))
* **l10n:** Update translations from Transifex ([3dc2827](https://github.com/nextcloud/mail/commit/3dc28277a1c39cb3cff74d42742030ab371e4cf5))
* **l10n:** Update translations from Transifex ([67d1d2a](https://github.com/nextcloud/mail/commit/67d1d2a2441f761d5076ec3c6b6cd199ed466a5b))
* **l10n:** Update translations from Transifex ([65b822d](https://github.com/nextcloud/mail/commit/65b822db0b11b54c64a809eb612a0e0f5e6f1b4a))
* **l10n:** Update translations from Transifex ([adf81ed](https://github.com/nextcloud/mail/commit/adf81edff2bc005bf943b7311c62aefa9d8fd00f))
* **l10n:** Update translations from Transifex ([dd0b743](https://github.com/nextcloud/mail/commit/dd0b743a10b3ea749fad2037333daf4d40d5760d))
* **l10n:** Update translations from Transifex ([2c49124](https://github.com/nextcloud/mail/commit/2c49124257d9b641e6fc021fbca09e949a6c4b3d))
* **l10n:** Update translations from Transifex ([b46373a](https://github.com/nextcloud/mail/commit/b46373a80c695b83249e9b3931f2ed661d924994))
* **l10n:** Update translations from Transifex ([2306934](https://github.com/nextcloud/mail/commit/2306934b4546131d02f4bee6d0660d20d9516d23))
* **l10n:** Update translations from Transifex ([e40e483](https://github.com/nextcloud/mail/commit/e40e483b9d2aa17d46a5be084b284df3abc22f2f))
* **l10n:** Update translations from Transifex ([684e75a](https://github.com/nextcloud/mail/commit/684e75a46d208bc6365b328e8c85df84e638354b))
* **l10n:** Update translations from Transifex ([0e361f0](https://github.com/nextcloud/mail/commit/0e361f06b008d6738db6bbbad70e49312533a932))
* **l10n:** Update translations from Transifex ([67b25e3](https://github.com/nextcloud/mail/commit/67b25e34a0dc9c8bce176817bc228e12e1f53821))
* **l10n:** Update translations from Transifex ([0fab187](https://github.com/nextcloud/mail/commit/0fab187e0a70b82c5230e36cdea5291b1b247d1f))
* **l10n:** Update translations from Transifex ([bff919e](https://github.com/nextcloud/mail/commit/bff919ee61c8b7e5905b285b25b60649242e7161))
* **l10n:** Update translations from Transifex ([6ddcf65](https://github.com/nextcloud/mail/commit/6ddcf65c22b81621dc0546eb9beaa2331fce44eb))
* **l10n:** Update translations from Transifex ([2ea9bf1](https://github.com/nextcloud/mail/commit/2ea9bf13cfd824930dde40847c538c2778bf759b))
* **l10n:** Update translations from Transifex ([3cd6222](https://github.com/nextcloud/mail/commit/3cd62224a25cb01bd16fabf6e3b1ccbf93153df6))
* **l10n:** Update translations from Transifex ([d972d43](https://github.com/nextcloud/mail/commit/d972d439a0eb2146e0104b065ea7d272f258f9a6))
* **l10n:** Update translations from Transifex ([be650ef](https://github.com/nextcloud/mail/commit/be650ef147914afc875123146a9f308f1a10df2d))
* **l10n:** Update translations from Transifex ([a3d8185](https://github.com/nextcloud/mail/commit/a3d81853bc79060c6c6364195053de8d775b53a0))
* **l10n:** Update translations from Transifex ([a87aa56](https://github.com/nextcloud/mail/commit/a87aa56436750fd601f7609ed74eb582ccec5011))
* **l10n:** Update translations from Transifex ([01f9f99](https://github.com/nextcloud/mail/commit/01f9f998114fade296d4fb8812d8c3aab1967719))
* **l10n:** Update translations from Transifex ([f1368ab](https://github.com/nextcloud/mail/commit/f1368ab5642d49db7db972bfcba74eb1a3529e6e))
* **l10n:** Update translations from Transifex ([d3ee1d5](https://github.com/nextcloud/mail/commit/d3ee1d5a2502ee7c406f0347271c8c9113825eb4))
* **l10n:** Update translations from Transifex ([f201a19](https://github.com/nextcloud/mail/commit/f201a197242e6208ede2c6461370ebe0dc9ff2bd))
* **l10n:** Update translations from Transifex ([2320679](https://github.com/nextcloud/mail/commit/2320679f03db9869f3cd01b7f6cdb9d29254dd1b))
* **l10n:** Update translations from Transifex ([d164bcb](https://github.com/nextcloud/mail/commit/d164bcbef87f0a224b34cce675c0d83996323b89))
* **l10n:** Update translations from Transifex ([b4a6221](https://github.com/nextcloud/mail/commit/b4a62211a44588abc9c8b623d268eacdfcd11a2c))
* **l10n:** Update translations from Transifex ([46c94b3](https://github.com/nextcloud/mail/commit/46c94b3d469dfd86b2274b8f6b82ce6afeb66b33))
* **l10n:** Update translations from Transifex ([428c205](https://github.com/nextcloud/mail/commit/428c2051be596be6a9f4c1964d55350163309d0e))
* **l10n:** Update translations from Transifex ([6016da4](https://github.com/nextcloud/mail/commit/6016da44d22cf8769fa03a02f5cb4a8811c810fb))
* **l10n:** Update translations from Transifex ([307a257](https://github.com/nextcloud/mail/commit/307a257a4d2fdb63c738458b2453b959af574467))
* **l10n:** Update translations from Transifex ([c6e018b](https://github.com/nextcloud/mail/commit/c6e018bfe874bc9197f4f9ca4aeac49fa1cfd1ab))
* **l10n:** Update translations from Transifex ([78ae7f4](https://github.com/nextcloud/mail/commit/78ae7f43a3588c9534e2cb3c60e470cbfbee86e7))
* **l10n:** Update translations from Transifex ([b8124ae](https://github.com/nextcloud/mail/commit/b8124ae1a006ab52aa9af1e007cbe643f28f9783))
* leftover design changes ([da0a40d](https://github.com/nextcloud/mail/commit/da0a40d67fc3ec32713254e44885249be5bf877c))
* list separators depending on sort by date ([1af3195](https://github.com/nextcloud/mail/commit/1af3195ae5a730baef2c4bcf4d1e048fa1b9bc25))
* mail pane resetting between layout changes ([73c34ff](https://github.com/nextcloud/mail/commit/73c34ff21d8e5fbdf51af6ddc1ef7ff63de7e153))
* migrate mail_accounts.oauth_refresh_token to Types::TEXT ([0341d64](https://github.com/nextcloud/mail/commit/0341d64fad418803831cad77f237e00a4f180843))
* **migration:** check if account service method exists ([4133178](https://github.com/nextcloud/mail/commit/41331785b627692f814c15fbfe43fe500f8f8516))
* **migration:** guard repair stop for possibly missing method ([edd7634](https://github.com/nextcloud/mail/commit/edd76340c32e0a0a349b9f6b512efb78e7a46839))
* **NewMessageModal:** keep formatting after minimizing ([63354f2](https://github.com/nextcloud/mail/commit/63354f29349cdeceb93ca239b157cfb2fe045329))
* **psalm:** remove unnecessary var declarations ([af228f6](https://github.com/nextcloud/mail/commit/af228f6abb86878f4378cc86e3caa09fbb6c64b1))
* **quick-actions:** adjust backend check for pinned actions order ([4251ca2](https://github.com/nextcloud/mail/commit/4251ca2dc6a0a09f23521ea72fb80380f9d7d9a3))
* **quick-actions:** apply action to all messages in a thread ([5ccc6a6](https://github.com/nextcloud/mail/commit/5ccc6a6c9162c188587df5d42ee06bf965229ad6))
* **quick-actions:** delete local steps ([08e379c](https://github.com/nextcloud/mail/commit/08e379c2dd0f44321726150609452ad20bfded3e))
* **quick-actions:** pin mark as spam as a last actions step ([a28adde](https://github.com/nextcloud/mail/commit/a28adde92e50c3758c28b22088feddf3d3deb848))
* **quickaction:** fix deleting quick action steps ([f8b67cf](https://github.com/nextcloud/mail/commit/f8b67cfb848d5f4420fafc795792796189f789ee))
* **quickaction:** log js error to console ([da5eae9](https://github.com/nextcloud/mail/commit/da5eae94614816bb75c6fd31a95ac92b6b47a8d5))
* render recipient info later ([03bee06](https://github.com/nextcloud/mail/commit/03bee066c6c168911151e0be71c16eb2dc2bbc4d))
* restore color menu in text/background selector ([6de3bb1](https://github.com/nextcloud/mail/commit/6de3bb1ab9e21f28703648926f451c6f46b5dcc3))
* schedule jobs on account provisioning ([5f9a313](https://github.com/nextcloud/mail/commit/5f9a3131ac6f31680255c616bc26e7938d1752a5))
* schedule repair sync job when adding an account ([eb41283](https://github.com/nextcloud/mail/commit/eb41283573f85cbef11bcfe40059b7930bea9802))
* **Settings:** redesign ([5448209](https://github.com/nextcloud/mail/commit/5448209267415ad71f877b104e420aaf0bd20ab9))
* **setup:** log when invalid hosts are used ([b415ab6](https://github.com/nextcloud/mail/commit/b415ab6672c5d90138d8834763d9a3683b0c4331))
* show user avatar in recipient info ([f67fd6b](https://github.com/nextcloud/mail/commit/f67fd6be188873e1a397829da7a1e82aa6cc42fe))
* **sieve:** improve filter ui ([29c3d5e](https://github.com/nextcloud/mail/commit/29c3d5ed87547835886e9a0f47d75d206008bd98))
* thread error message handling ([7593d60](https://github.com/nextcloud/mail/commit/7593d6099f254930fdbb63bc08398bcaa85c5e3d))
* toolbar dropdown and height bug ([90e78c1](https://github.com/nextcloud/mail/commit/90e78c16ad80edec5209d527cebd9cd6968de016))
* **ui:** Don't outline checkmark icons ([46e0a10](https://github.com/nextcloud/mail/commit/46e0a108843b3a3661d3da6eb4a793148b9c5a95)), closes [#11322](https://github.com/nextcloud/mail/issues/11322)
* **ui:** escape envelope subject line ([36b5d21](https://github.com/nextcloud/mail/commit/36b5d211eedbaeb3e4b41aaa2b0fea59bd52e285))
* **ui:** handle mailbox sorting of 'all' and unknown special use ([913342b](https://github.com/nextcloud/mail/commit/913342b0d2fd0be25186cb39b31916b72a188ced))
* **ui:** migrate to the new radio groups for app settings ([cef6238](https://github.com/nextcloud/mail/commit/cef62387b304a927b3ffb5f8a4cfe124452e88c2))
* **ui:** use filled icons for active navigation mailboxes ([2b78ce1](https://github.com/nextcloud/mail/commit/2b78ce1961414d2242dcc7f71b035e91d42c176a))
* **ui:** use new NcKbd component ([65f6c61](https://github.com/nextcloud/mail/commit/65f6c61c686f0b89f25a5be16965abe29e4aeff2))
* validate email address in recipient picker ([0d7ceb1](https://github.com/nextcloud/mail/commit/0d7ceb1fb77820595b799540e25d29649a3e7988))
* warning for accounts that can't connect ([1ee0d5d](https://github.com/nextcloud/mail/commit/1ee0d5d76912fbe30e205f5a4c0768ef6960c5da))


### Features

* **composer:** send message on Ctrl+Enter ([0e848de](https://github.com/nextcloud/mail/commit/0e848deae3c4fadf7f70aebda3db001d554a420a))
* **settings:** add bordered wrapper to signature editor for clearer boundary ([0675a17](https://github.com/nextcloud/mail/commit/0675a1756303159fa8b84f35eff52ee52c81c6ab))
* show mail version in settings ([d206d4d](https://github.com/nextcloud/mail/commit/d206d4dfc68e589284418fbcfb82ea54e2000148))


### Performance Improvements

* switch webpack mode to lazy ([9d8f1f3](https://github.com/nextcloud/mail/commit/9d8f1f32219fbd21e61c66794b0ff64e2bf830f9))



# [5.5.0-rc.1](https://github.com/nextcloud/mail/compare/v5.2.0-beta.1...v5.5.0-rc.1) (2025-09-11)


### Bug Fixes

* **ai-integration:** set the language explicitly for message summary ([ca141ee](https://github.com/nextcloud/mail/commit/ca141eeed5f90a5b1348c2f7c3d6b24680557edb))
* **AliasSettings:** alignment ([84233ab](https://github.com/nextcloud/mail/commit/84233ab11532efd238c876f92d3f5b60e3faabad))
* avoid polluting the logs in the task processing event listner ([ab9cd93](https://github.com/nextcloud/mail/commit/ab9cd9338b2de6bf6c2daee9d291c9c995ed7517))
* ckeditor dropdown overlaping ([59904c2](https://github.com/nextcloud/mail/commit/59904c2c6b2d3476a4e3bb2cfdb23cdb44809bd3))
* clear search icon should not be outline ([ab21936](https://github.com/nextcloud/mail/commit/ab2193695614d46132416effbe41b4bb5921896d))
* **deps:** bump @iframe-resizer/child from 5.5.0 to ^5.5.1 (main) ([#11451](https://github.com/nextcloud/mail/issues/11451)) ([fbb7d7b](https://github.com/nextcloud/mail/commit/fbb7d7b61d0c666f984ec81de2da11139e1f211e))
* **deps:** bump @iframe-resizer/child from 5.5.1 to ^5.5.2 ([ed1fbcb](https://github.com/nextcloud/mail/commit/ed1fbcb085d326fdcecdeb792f6833ca2b325967))
* **deps:** bump @iframe-resizer/child from 5.5.2 to ^5.5.3 (main) ([#11583](https://github.com/nextcloud/mail/issues/11583)) ([03dedb7](https://github.com/nextcloud/mail/commit/03dedb7baf7205d8aac8429d05b0200f2672a5c0))
* **deps:** bump @iframe-resizer/child from 5.5.3 to ^5.5.5 (main) ([#11612](https://github.com/nextcloud/mail/issues/11612)) ([0625a6f](https://github.com/nextcloud/mail/commit/0625a6f9d4216454dc5aaf9276e3091085920f40))
* **deps:** bump @iframe-resizer/parent from 5.4.7 to ^5.5.1 (main) ([#11452](https://github.com/nextcloud/mail/issues/11452)) ([e7dd17a](https://github.com/nextcloud/mail/commit/e7dd17add842d88f5a05e2e1fcaaa92275208f07))
* **deps:** bump @iframe-resizer/parent from 5.5.1 to ^5.5.2 (main) ([#11483](https://github.com/nextcloud/mail/issues/11483)) ([c563201](https://github.com/nextcloud/mail/commit/c563201340e02673d364e10efeef4bacc3050624))
* **deps:** bump @iframe-resizer/parent from 5.5.2 to ^5.5.3 (main) ([#11584](https://github.com/nextcloud/mail/issues/11584)) ([67174a9](https://github.com/nextcloud/mail/commit/67174a9f80d80b8cf3cc2f28fbe5d72da11b541b))
* **deps:** bump @iframe-resizer/parent from 5.5.3 to ^5.5.5 (main) ([#11613](https://github.com/nextcloud/mail/issues/11613)) ([5be27cf](https://github.com/nextcloud/mail/commit/5be27cf2cf00b72fcd4526f164ec2c773e46e00c))
* **deps:** bump @nextcloud/files from 3.10.2 to ^3.12.0 ([deef58a](https://github.com/nextcloud/mail/commit/deef58a71e8801dc0c5e515295d03686ece51ff3))
* **deps:** bump @nextcloud/initial-state from 2.2.0 to v3 ([4529411](https://github.com/nextcloud/mail/commit/452941193bd47e1deb5da403b9ef06ac12d05c25))
* **deps:** bump @nextcloud/vue from 8.27.0 to ^8.28.0 ([88bdf89](https://github.com/nextcloud/mail/commit/88bdf891061228035dea3ddfe6d360a79a8cca33))
* **deps:** bump @nextcloud/vue to ^8.30.0 ([f417737](https://github.com/nextcloud/mail/commit/f4177370703e0f9589ca11e89c72535a7782ee8b))
* **deps:** bump core-js from 3.43.0 to ^3.45.0 ([4932f23](https://github.com/nextcloud/mail/commit/4932f23e4d0fc76c74b602a7cd7e631e77d7dab6))
* **deps:** bump ical.js from 2.2.0 to ^2.2.1 ([13f5e61](https://github.com/nextcloud/mail/commit/13f5e61ef534906b8c7dc1ebb5cd36c1c9b85a24))
* **deps:** bump js-base64 from 3.7.7 to ^3.7.8 (main) ([#11501](https://github.com/nextcloud/mail/issues/11501)) ([ded3bda](https://github.com/nextcloud/mail/commit/ded3bda4d340bffd12adcdd52b6253b3c9170431))
* **deps:** bump linkifyjs to v4.3.2 ([ec06a65](https://github.com/nextcloud/mail/commit/ec06a658d8fc89369dabedb2e70dc1818f48c245))
* **deps:** bump p-limit from 5.0.0 to v6 ([4d6501a](https://github.com/nextcloud/mail/commit/4d6501ac9952a57bf9a38b47f497113d7af7e008))
* **deps:** bump sabberworm/php-css-parser from 8.8.0 to ^8.9.0 (main) ([#11475](https://github.com/nextcloud/mail/issues/11475)) ([a96c15d](https://github.com/nextcloud/mail/commit/a96c15d684506a68817817f0e0c3ce6af567ec2c))
* **deps:** bump sha.js from 2.4.11 to 2.4.12 ([461a9cf](https://github.com/nextcloud/mail/commit/461a9cfedcd62a89d236ae86421d9c3ffd519a18))
* **deps:** bump stylelint from 16.20.0 to ^16.23.1 (main) ([#11476](https://github.com/nextcloud/mail/issues/11476)) ([eac87aa](https://github.com/nextcloud/mail/commit/eac87aa75304bd0ecfda0425c84ea27477d83bf3))
* **deps:** bump uuid from 9.0.1 to v11 ([243172c](https://github.com/nextcloud/mail/commit/243172c9c8ebaaa2e0feb3907aa4dbe21842f133))
* **deps:** bump youthweb/urllinker from 2.0.0 to ^2.1.0 (main) ([#11477](https://github.com/nextcloud/mail/issues/11477)) ([e4cc571](https://github.com/nextcloud/mail/commit/e4cc571bef4399dbc1ec66c4238857b087db08c1))
* **deps:** update symfony/process to 5.4.46 ([569e6b9](https://github.com/nextcloud/mail/commit/569e6b9c5ce88c2874e969d9de55e176e0043b67))
* **dns:** Update public suffix list ([c29ef10](https://github.com/nextcloud/mail/commit/c29ef10955207b12213bd3781bcea2870d1f51a4))
* **dns:** Update public suffix list ([e9c9068](https://github.com/nextcloud/mail/commit/e9c90681350a547bb750f29b2f17da9d81f83e53))
* envelope max height ([2e88454](https://github.com/nextcloud/mail/commit/2e88454c46fae764a42e8f43779f4d48241c52b5))
* **Envelope:** fix oneline mode envelopes jumping when hovering avatars ([#11641](https://github.com/nextcloud/mail/issues/11641)) ([79e09a1](https://github.com/nextcloud/mail/commit/79e09a1d301ea3e762f9608aa62a30dec7d1cd6a))
* **EnvelopeSkeleton:** make action hover area square again ([13cc096](https://github.com/nextcloud/mail/commit/13cc096a30ad19fb5a5aed1a23dca4a774f15d36))
* imip cancelled icon should be filled ([222dad1](https://github.com/nextcloud/mail/commit/222dad14b866e40f8ad548a4784f7b7733b860c8))
* improve the height and width of threads ([217f086](https://github.com/nextcloud/mail/commit/217f08620eaff42685933654bbcbbeadd94a1b0c))
* **l10n:** Update translations from Transifex ([8cbc64b](https://github.com/nextcloud/mail/commit/8cbc64be123186ba8271c5684df1f685bb7f451d))
* **l10n:** Update translations from Transifex ([14d2b10](https://github.com/nextcloud/mail/commit/14d2b105c7fce21368db46f58c93c68be349fd8c))
* **l10n:** Update translations from Transifex ([d58c2b5](https://github.com/nextcloud/mail/commit/d58c2b5fcbad02d7becc6466ef21464e858ab5e4))
* **l10n:** Update translations from Transifex ([3a3151a](https://github.com/nextcloud/mail/commit/3a3151af5f54767d7355a950c74477c8a46a63ce))
* **l10n:** Update translations from Transifex ([d3fe84d](https://github.com/nextcloud/mail/commit/d3fe84d53f68598a93d2b44183d6233452e1a6dd))
* **l10n:** Update translations from Transifex ([9290530](https://github.com/nextcloud/mail/commit/9290530f5f29e3a4a021ec91645a10042199b4f3))
* **l10n:** Update translations from Transifex ([c9f26dc](https://github.com/nextcloud/mail/commit/c9f26dc55a3a6740fdb0daf2d2d18182ebcdcda6))
* **l10n:** Update translations from Transifex ([90a0fd5](https://github.com/nextcloud/mail/commit/90a0fd51400150b678303c39a68dd4d40473f00b))
* **l10n:** Update translations from Transifex ([36360a3](https://github.com/nextcloud/mail/commit/36360a3f71c96a209a4355dabb03b1380a7611c3))
* **l10n:** Update translations from Transifex ([a102a6e](https://github.com/nextcloud/mail/commit/a102a6e36687e4e030a3848c044dc7c255de74e9))
* **l10n:** Update translations from Transifex ([c5116a7](https://github.com/nextcloud/mail/commit/c5116a7d6e9214cc9b2ace7cd583388b16ef0731))
* **l10n:** Update translations from Transifex ([b076b44](https://github.com/nextcloud/mail/commit/b076b4422b297d8c77249107320c8ef8a6b4547c))
* **l10n:** Update translations from Transifex ([61df478](https://github.com/nextcloud/mail/commit/61df47864d09f0f3124e56b3e2f0241c84de83b6))
* **l10n:** Update translations from Transifex ([7ca9af7](https://github.com/nextcloud/mail/commit/7ca9af720d5d837c9a8b29dc55b10dfd89bc9c4d))
* **l10n:** Update translations from Transifex ([f9e8db7](https://github.com/nextcloud/mail/commit/f9e8db7ea23ff350e2a5cffdb49adbe6f2932293))
* **l10n:** Update translations from Transifex ([12ed5be](https://github.com/nextcloud/mail/commit/12ed5be776b49a895399ce8a3bdd52733787217c))
* **l10n:** Update translations from Transifex ([af95f12](https://github.com/nextcloud/mail/commit/af95f12cb147df5fd83e783fb3949684d4d9e314))
* **l10n:** Update translations from Transifex ([607c73b](https://github.com/nextcloud/mail/commit/607c73ba81bf7c79de107fa56ac2bd861d9c1db0))
* **l10n:** Update translations from Transifex ([a61e1b9](https://github.com/nextcloud/mail/commit/a61e1b93d8a4a085db1616d4a9cb14c407369f12))
* **l10n:** Update translations from Transifex ([ee5e864](https://github.com/nextcloud/mail/commit/ee5e864bdf16649e594f74c0bb9bc114e466a1d0))
* **l10n:** Update translations from Transifex ([70a04cd](https://github.com/nextcloud/mail/commit/70a04cd8aa2a23b56a655b94af8b34ccc0148b8e))
* **l10n:** Update translations from Transifex ([7f023a0](https://github.com/nextcloud/mail/commit/7f023a06dc0db1fe403aa64a2ceb57d9b17147b9))
* **l10n:** Update translations from Transifex ([e5e9ec8](https://github.com/nextcloud/mail/commit/e5e9ec8764bd26732f1ea6ad91b4e165011c25ac))
* **l10n:** Update translations from Transifex ([3f9e474](https://github.com/nextcloud/mail/commit/3f9e474486e90d6e48d3e40b70a4c72611ea2dcf))
* **l10n:** Update translations from Transifex ([3356ea2](https://github.com/nextcloud/mail/commit/3356ea2ebd5ee1ba344b60dfa5f40ae607e7ba19))
* **l10n:** Update translations from Transifex ([eeced61](https://github.com/nextcloud/mail/commit/eeced61bcf4d4eaec87924f94c8160acafd0682a))
* **l10n:** Update translations from Transifex ([2ad3966](https://github.com/nextcloud/mail/commit/2ad3966c3ea5606436387b67da1d4807eb47587a))
* **l10n:** Update translations from Transifex ([cfdcf75](https://github.com/nextcloud/mail/commit/cfdcf757f2fe7a6936569d3c861bba1b1004fe05))
* **l10n:** Update translations from Transifex ([697c69b](https://github.com/nextcloud/mail/commit/697c69b5841c01a25b8cf7b0e4fed67d3443188f))
* **l10n:** Update translations from Transifex ([2f1c003](https://github.com/nextcloud/mail/commit/2f1c003418e40b7edad25f1f498e43e2b773a7d1))
* **l10n:** Update translations from Transifex ([36f0e7f](https://github.com/nextcloud/mail/commit/36f0e7fd38568d944000736136c94bb1b7a261a3))
* **l10n:** Update translations from Transifex ([e2c468f](https://github.com/nextcloud/mail/commit/e2c468fac3115bdd6d27c16b9009377421416c74))
* **l10n:** Update translations from Transifex ([c8f646c](https://github.com/nextcloud/mail/commit/c8f646c09d5d0c405babdefa026cf6a5ac2b1d2f))
* **l10n:** Update translations from Transifex ([3f1a40c](https://github.com/nextcloud/mail/commit/3f1a40c9b23ee7f9ba9ac3610cb877d8d8a59800))
* **l10n:** Update translations from Transifex ([481be86](https://github.com/nextcloud/mail/commit/481be86a5abe74d2b6e11ee7823e1ff9997b7d4f))
* Overwrite php-stemmer dependency from RubixML for PHP 8.4 compatibility ([cb94091](https://github.com/nextcloud/mail/commit/cb94091f38006b5bb1255edea7b5d836a5f647ba))
* reply buttons spacing ([989f540](https://github.com/nextcloud/mail/commit/989f540d22e398bce6b58c467bda93932b5f06db))
* **settings:** add missing mail settings heading ([a94cd4e](https://github.com/nextcloud/mail/commit/a94cd4e30cf2800d1e695dc805c549b6f1fae300))
* specify which mailbox to load more from ([e196775](https://github.com/nextcloud/mail/commit/e1967756d49467085fbad138f7c67c0881b10146))
* **text-blocks:** allow editing in composer and open api for non admin users ([d93d974](https://github.com/nextcloud/mail/commit/d93d974bf8642e80792402c23546391e2985561d))
* thread heading alignment and participants ([ea01e40](https://github.com/nextcloud/mail/commit/ea01e402f79b90c0792771e03980abec73165781))
* thread scrolls to middle of iframe ([77a91ad](https://github.com/nextcloud/mail/commit/77a91ad7765a9ec344c5987a8efe1834c9101343))
* **translation:** respect llm admin setting ([0b0e279](https://github.com/nextcloud/mail/commit/0b0e27977a69a6315fca731f65f554ee758e2e9b))
* **ui:** adapt setup page to fluid logo ([bff428d](https://github.com/nextcloud/mail/commit/bff428d7c78502008d296e232d998b0778eca37b))
* **ui:** replace download/upload icons with tray icons ([fe6c15f](https://github.com/nextcloud/mail/commit/fe6c15fe67478664e0021707a0e450d4d3d7e75b))
* **ui:** replace wrongly sized and jumping checkbox loading icon ([668f7b6](https://github.com/nextcloud/mail/commit/668f7b6c4b3017f0a65f486435d4ca81327d1399))
* **ui:** resize action icons from 16px to 20px ([d6810da](https://github.com/nextcloud/mail/commit/d6810da2a5d1fc60d632234865542962acdf7ddb))
* **ui:** resize action icons from 16px to 20px ([99fbdda](https://github.com/nextcloud/mail/commit/99fbdda306f7efd3c52bb98a4f4937f92eb2de2f))
* **ui:** resize button icons from 16px to 20px ([9c059b8](https://github.com/nextcloud/mail/commit/9c059b85d13ca4161f793d9fc2de537de66b726b))
* **ui:** resize inline icons from 16px to 20px ([e8a8d89](https://github.com/nextcloud/mail/commit/e8a8d89de6c92fd70fa2e1d5dbd9afe7c5837487))
* **ui:** revert composer session close icon to filled variant ([e10d9da](https://github.com/nextcloud/mail/commit/e10d9da41655955376268d3c342a63260b574aa0))
* **ui:** revert recipient delete icon to filled variant ([6468edb](https://github.com/nextcloud/mail/commit/6468edb42a4248312c91d3570dac4a133a610dcd))
* **ui:** show box-shadow for fluid design button all the time ([03b5861](https://github.com/nextcloud/mail/commit/03b5861d70b854704caa47269cbb999f583fe057))
* **ui:** use fluid background image for the setup view ([f88dec6](https://github.com/nextcloud/mail/commit/f88dec649b44f9ab8e38a767016a4e1c26ba7235))
* **ui:** use gradient as fallback for themed fluid design ([b3ebb27](https://github.com/nextcloud/mail/commit/b3ebb2787814f4c075f495b1eb04ea66f00dee2a))
* update wording for mailvelope ([b51ed32](https://github.com/nextcloud/mail/commit/b51ed32d53b4336ab7d7aa76d366a557f09738ce))
* white space between section titles ([9469c7b](https://github.com/nextcloud/mail/commit/9469c7be51d0743cb722f110263700d126cb218c))


### Features

* adjust background sync on user activity ([febaba1](https://github.com/nextcloud/mail/commit/febaba187da4dd60410ccfad738fe80d5af619fa))
* **ai-integration:** detect if message needs translation ([4a2b238](https://github.com/nextcloud/mail/commit/4a2b2389f31f084d8b7856f4a4bd84ed22c27f41))
* **deps:** add Nextcloud 33 support ([df5795d](https://github.com/nextcloud/mail/commit/df5795dab59e95fd43a00e84c82544ada65a43ea))
* introduce quick actions ([cc1047c](https://github.com/nextcloud/mail/commit/cc1047c7c884711144e229174914c102f8a5fd13))
* make summary thread similar to normal thread style ([997c19e](https://github.com/nextcloud/mail/commit/997c19e0553c9ee7ecc244e778c006e849d2ea8f))
* make thread elements have the same space around it ([ec2173c](https://github.com/nextcloud/mail/commit/ec2173c77ab9a6266dbb3499a32350df8b7d180f))
* quick actions frontend ([97fb6a5](https://github.com/nextcloud/mail/commit/97fb6a516ba8510c054e9e7740f5bce72601f563))
* reply message with meeting ([37be07c](https://github.com/nextcloud/mail/commit/37be07c664b5b3aad2c4d9135f9412766edd7cd1))
* split envelopes by time of arrival ([eaa7405](https://github.com/nextcloud/mail/commit/eaa740528c1284b79aa3291bcbfd20f907608f64))
* **ui:** add fluid design ([85f0628](https://github.com/nextcloud/mail/commit/85f06283836e7243496c20d37d2565aafcb0f6ea))



# [5.2.0-beta.1](https://github.com/nextcloud/mail/compare/v5.2.0-alpha.1...v5.2.0-beta.1) (2025-08-04)


### Bug Fixes

* add html and source editing support ([ff1f7d8](https://github.com/nextcloud/mail/commit/ff1f7d885c3c06850e08e969c5b6b35af8bc8c81))
* add translator note for account settings folder search ([a702a23](https://github.com/nextcloud/mail/commit/a702a233388163a3898b993bb0d5a43415e28192))
* **avatar:** handle null bodies ([b8f452b](https://github.com/nextcloud/mail/commit/b8f452bba27a059681f33b7842aa2b5c0ab2cc57))
* avoid invalid false return type ([d0f4b55](https://github.com/nextcloud/mail/commit/d0f4b556531a1271f11f3164093eb62699f48a28))
* button aria label and roles ([e38d831](https://github.com/nextcloud/mail/commit/e38d831869cbf9ef38d951b3c2d6fa3da2c0790d))
* **caldav:** invalid import of davclient ([376942d](https://github.com/nextcloud/mail/commit/376942d81cf95b462196aca6f629f7bfc258a24c))
* **classification:** use global default for new messages too ([d4e171b](https://github.com/nextcloud/mail/commit/d4e171bdac87390067fe5f4b0db10adef1dfcbe7))
* close modal when send is clicked ([3ef6947](https://github.com/nextcloud/mail/commit/3ef694729bfbba27767b70c5219d772e2553c8fa))
* **composer:** allow attaching shared files again ([214680a](https://github.com/nextcloud/mail/commit/214680adb43fd6216dd7c8ab8da5595e48c8c718))
* **deps:** Apply npm audit fix ([3c447b7](https://github.com/nextcloud/mail/commit/3c447b769a2b9e296ab8ac8adb91a1f15b0601a4))
* **deps:** Apply npm audit fix ([3822226](https://github.com/nextcloud/mail/commit/3822226ff7cde3f6d616b3a904888517b452ab8c))
* **deps:** Apply npm audit fix ([6e90100](https://github.com/nextcloud/mail/commit/6e9010004196f21b30da57773e4eb6ff688fc063))
* **deps:** Apply npm audit fix ([f538159](https://github.com/nextcloud/mail/commit/f538159f3abf69672a4df4498862b88676bc9c92))
* **deps:** bump @iframe-resizer/child from 5.4.6 to ^5.4.7 (main) ([#11374](https://github.com/nextcloud/mail/issues/11374)) ([41547fa](https://github.com/nextcloud/mail/commit/41547faa6bd9e9e672d49e5659e48b3f74aadf37))
* **deps:** bump @iframe-resizer/child from 5.4.7 to ^5.5.0 (main) ([#11430](https://github.com/nextcloud/mail/issues/11430)) ([b0947e6](https://github.com/nextcloud/mail/commit/b0947e64704972de8e2229d3ad0c0c1446ce0d17))
* **deps:** bump @iframe-resizer/parent from 5.4.6 to ^5.4.7 (main) ([#11375](https://github.com/nextcloud/mail/issues/11375)) ([c9fc35a](https://github.com/nextcloud/mail/commit/c9fc35aad941303316dada6e9508cf98d475b2e8))
* **deps:** bump @nextcloud/auth from 2.5.1 to ^2.5.2 (main) ([#11376](https://github.com/nextcloud/mail/issues/11376)) ([c15e8c3](https://github.com/nextcloud/mail/commit/c15e8c308336cc7645934f090c70ceb069667145))
* **deps:** bump @nextcloud/calendar-js from 8.1.2 to ^8.1.3 ([4c8363e](https://github.com/nextcloud/mail/commit/4c8363e9c3b36fef917b310e9c21092e37b52cb9))
* **deps:** bump @nextcloud/calendar-js from 8.1.3 to ^8.1.4 ([378405e](https://github.com/nextcloud/mail/commit/378405e2a7967ad795507275a4753af0cbaaf622))
* **deps:** bump @nextcloud/cdav-library from 1.5.3 to v2 ([08bff41](https://github.com/nextcloud/mail/commit/08bff4199ee5f1e3adfde894d4aaccbe7dafecdb))
* **deps:** bump @nextcloud/cdav-library from 2.1.0 to ^2.1.1 (main) ([#11409](https://github.com/nextcloud/mail/issues/11409)) ([2914a63](https://github.com/nextcloud/mail/commit/2914a6312556302b179eb602888bf31921d05d4d))
* **deps:** bump @nextcloud/dialogs from 5.3.8 to v6 ([53cfc3e](https://github.com/nextcloud/mail/commit/53cfc3ef45446903a13c70cb3dae76bc5a878195))
* **deps:** bump @nextcloud/l10n from 3.2.0 to ^3.3.0 (main) ([#11227](https://github.com/nextcloud/mail/issues/11227)) ([ed941e8](https://github.com/nextcloud/mail/commit/ed941e86f1dcbc8e81da99417e406eb83ebb0649))
* **deps:** bump @nextcloud/l10n from 3.4.0 to ^3.4.0 (main) ([#11427](https://github.com/nextcloud/mail/issues/11427)) ([e9f785c](https://github.com/nextcloud/mail/commit/e9f785c9d532fe21fd77a52d288702f1cf9240e2))
* **deps:** bump @nextcloud/moment from 1.3.4 to ^1.3.5 (main) ([#11410](https://github.com/nextcloud/mail/issues/11410)) ([29f0f8e](https://github.com/nextcloud/mail/commit/29f0f8ef908e2c70ebec94d0aac6e52795f565ef))
* **deps:** bump @nextcloud/sharing from 0.2.4 to ^0.2.5 ([f4f3535](https://github.com/nextcloud/mail/commit/f4f35358b044213e2938a1a9bf5412fed7f94323))
* **deps:** bump @nextcloud/vue from 8.27.0 to ^8.27.0 ([ef701cb](https://github.com/nextcloud/mail/commit/ef701cbf0c216469ee16012e50bc08759e80658d))
* **deps:** bump amphp/parallel and amphp/process for PHP8.4 compat ([8d0ef72](https://github.com/nextcloud/mail/commit/8d0ef72c8fe3b840a7a17c31159ee18d58453438))
* **deps:** bump core-js from 3.42.0 to ^3.43.0 (main) ([#11256](https://github.com/nextcloud/mail/issues/11256)) ([8b9a531](https://github.com/nextcloud/mail/commit/8b9a531b9c7d8dfefe221a1bff30aaac0254d87d))
* **deps:** bump dompurify from 3.2.5 to ^3.2.6 (main) ([#11180](https://github.com/nextcloud/mail/issues/11180)) ([fbbf4bf](https://github.com/nextcloud/mail/commit/fbbf4bfd15000113755fa37d76634683c10282d1))
* **deps:** bump form-data to v4.0.4 ([71d52ca](https://github.com/nextcloud/mail/commit/71d52ca16c25bc19f5e84f54c41bca8433706d03))
* **deps:** bump ical.js from 2.1.0 to ^2.2.0 (main) ([#11343](https://github.com/nextcloud/mail/issues/11343)) ([10d46f5](https://github.com/nextcloud/mail/commit/10d46f5714f081a487a84cdae353e23fb266c7fc))
* **deps:** bump nextcloud/kitinerary-bin from 1.0.3 to ^1.0.4 (main) ([#11181](https://github.com/nextcloud/mail/issues/11181)) ([cc4b6af](https://github.com/nextcloud/mail/commit/cc4b6afa0dca2559be3f7253c7d41598c833b5d3))
* **deps:** bump ramda from 0.30.1 to ^0.31.3 ([0f5d1cb](https://github.com/nextcloud/mail/commit/0f5d1cba25f079fb36ca802ed37872c05b2f9d66))
* **deps:** bump stylelint from 16.19.1 to ^16.20.0 (main) ([#11248](https://github.com/nextcloud/mail/issues/11248)) ([0d95338](https://github.com/nextcloud/mail/commit/0d95338d7597d7f77d691ea921a6bc8e295cd01c))
* **deps:** bump webdav from 4.11.4 to v4.11.5 (main) ([#11246](https://github.com/nextcloud/mail/issues/11246)) ([6359d2b](https://github.com/nextcloud/mail/commit/6359d2b9e6e1c7ca9fa6b40343b62b9ee4cea1b4))
* **dns:** Update public suffix list ([6096398](https://github.com/nextcloud/mail/commit/6096398a88ea3065ddf48afa895d1a70c6e9d4fd))
* **dns:** Update public suffix list ([990031a](https://github.com/nextcloud/mail/commit/990031a8be090ff5fe55bab5647f8be921d0536f))
* **dns:** Update public suffix list ([5ea2259](https://github.com/nextcloud/mail/commit/5ea2259e2963106d27fcdae78119b43fa322d0a5))
* **dns:** Update public suffix list ([fb7762c](https://github.com/nextcloud/mail/commit/fb7762c3ac5fe23845b04540b0a7f63211055791))
* **dns:** Update public suffix list ([f8bf4ec](https://github.com/nextcloud/mail/commit/f8bf4eccbd37a6a529d365e4d7e60889f9b56b08))
* don't propagate click event on reply ([56ac6af](https://github.com/nextcloud/mail/commit/56ac6af0c3f2f738d64797538530c84f66c9a008))
* **filters:** Use contains operator for from and to header ([8d79ff2](https://github.com/nextcloud/mail/commit/8d79ff231cec394d4e90b2b429f1df8e55650936))
* html message alignment ([7fde440](https://github.com/nextcloud/mail/commit/7fde440d186faf3bf7724144d56b169db7f03ade))
* **imip:** hide warning about email mismatch for imip replies ([aca57c4](https://github.com/nextcloud/mail/commit/aca57c45338b542899c25ec02c6172bca66982fa))
* **imip:** process imip messages more frequently ([881c2a5](https://github.com/nextcloud/mail/commit/881c2a593dffa9dfe3c30cdb0a59103ed1f02623))
* invitation title on small screen ([d268bb8](https://github.com/nextcloud/mail/commit/d268bb8f5e7e5b4c2f68020a7033f9b02fdecf8a))
* **l10n:** remove trailing space and allow RTL for drafts ([a9acabc](https://github.com/nextcloud/mail/commit/a9acabca1240eeb2d96c32611beed708e5a958c6))
* **l10n:** Update translations from Transifex ([f341e23](https://github.com/nextcloud/mail/commit/f341e236d868d252d930f90d5aa407a9d775598f))
* **l10n:** Update translations from Transifex ([7520191](https://github.com/nextcloud/mail/commit/7520191dfbc3b848bb990fd0c8dab0fcebc2ca8c))
* **l10n:** Update translations from Transifex ([c9eb41d](https://github.com/nextcloud/mail/commit/c9eb41d382944c6293b222f9daff982836437d6f))
* **l10n:** Update translations from Transifex ([34ee755](https://github.com/nextcloud/mail/commit/34ee75530288bda133637101eb5a5dad1f22a82e))
* **l10n:** Update translations from Transifex ([be60d8b](https://github.com/nextcloud/mail/commit/be60d8bd43af9455a44e678bd06359a7cb9532c2))
* **l10n:** Update translations from Transifex ([b1d0931](https://github.com/nextcloud/mail/commit/b1d0931b0d85fec5d76740446836f5d086d929da))
* **l10n:** Update translations from Transifex ([0911657](https://github.com/nextcloud/mail/commit/0911657911162a5fec675b22b38510bde70fdc18))
* **l10n:** Update translations from Transifex ([b0aa0c8](https://github.com/nextcloud/mail/commit/b0aa0c8edbf4c77d061976a2513e6d17a8fc7944))
* **l10n:** Update translations from Transifex ([8d02123](https://github.com/nextcloud/mail/commit/8d021232fc5a74ebe9f706e4bd0f0c9d0b165ae0))
* **l10n:** Update translations from Transifex ([4e860ae](https://github.com/nextcloud/mail/commit/4e860aed21035bd4dc49ea699c1fd25436cd3c4b))
* **l10n:** Update translations from Transifex ([fe04747](https://github.com/nextcloud/mail/commit/fe047476f447551da02d066ee5f0d4015ae0ab94))
* **l10n:** Update translations from Transifex ([6568fd8](https://github.com/nextcloud/mail/commit/6568fd8858fac930eb67e45c0fbea675439c21c1))
* **l10n:** Update translations from Transifex ([a79ef67](https://github.com/nextcloud/mail/commit/a79ef6780061910d8010a5fb5d881656202f2f5d))
* **l10n:** Update translations from Transifex ([2590c76](https://github.com/nextcloud/mail/commit/2590c76c2dbb8ea52435f6e648a51d104c590a0b))
* **l10n:** Update translations from Transifex ([b741e2d](https://github.com/nextcloud/mail/commit/b741e2d0da217a63bcfd3cdbe0edfe97357b1824))
* **l10n:** Update translations from Transifex ([45cbe3f](https://github.com/nextcloud/mail/commit/45cbe3f8ef9c3e855ddbeed2487811d767c8c0a0))
* **l10n:** Update translations from Transifex ([ee76fff](https://github.com/nextcloud/mail/commit/ee76fffca11451414c40b60bad49e4486e49de81))
* **l10n:** Update translations from Transifex ([4dd274f](https://github.com/nextcloud/mail/commit/4dd274ffe670e752b8ccaf0415e866e9f16b2744))
* **l10n:** Update translations from Transifex ([6002661](https://github.com/nextcloud/mail/commit/600266130fd8d931e46359c4b8c18ca94b248a83))
* **l10n:** Update translations from Transifex ([c92032c](https://github.com/nextcloud/mail/commit/c92032c7f08fcc59a223dc621a2ac218e43aa208))
* **l10n:** Update translations from Transifex ([5d4a2be](https://github.com/nextcloud/mail/commit/5d4a2becb7e8bbce8788579af155a712f4933a60))
* **l10n:** Update translations from Transifex ([5b2695e](https://github.com/nextcloud/mail/commit/5b2695e63cbc07dd56eae99a51b36d6745a67e56))
* **l10n:** Update translations from Transifex ([3f79191](https://github.com/nextcloud/mail/commit/3f79191fdf2a68f164ded7233fa7da7eac056945))
* **l10n:** Update translations from Transifex ([4e381eb](https://github.com/nextcloud/mail/commit/4e381ebbaf99b182867efcadef2f00fb596768de))
* **l10n:** Update translations from Transifex ([5d13aac](https://github.com/nextcloud/mail/commit/5d13aacd343883b2c7ace01db7280a0664c0a6e4))
* **l10n:** Update translations from Transifex ([d82e8f3](https://github.com/nextcloud/mail/commit/d82e8f3c3398ad54c921217f5b1238dc8683bebc))
* **l10n:** Update translations from Transifex ([b8bcc35](https://github.com/nextcloud/mail/commit/b8bcc35a47105712031485bd0660503c709bafa9))
* **l10n:** Update translations from Transifex ([98f36b1](https://github.com/nextcloud/mail/commit/98f36b146dd5ccc8ba6a22717349185a0429759a))
* **l10n:** Update translations from Transifex ([a64a503](https://github.com/nextcloud/mail/commit/a64a50389ccb64786ad7078641d453468b6da152))
* **l10n:** Update translations from Transifex ([3a7babe](https://github.com/nextcloud/mail/commit/3a7babefc2c3c76c69cc89caf4eb88f89b3c14cf))
* **l10n:** Update translations from Transifex ([7e8dfe2](https://github.com/nextcloud/mail/commit/7e8dfe265a2a5ad9d767bcd062ebcd7fa3810971))
* **l10n:** Update translations from Transifex ([e5de9ef](https://github.com/nextcloud/mail/commit/e5de9ef94d16d1c7605dd93d1ef71ceabdeb9bf4))
* **l10n:** Update translations from Transifex ([5e1fb1c](https://github.com/nextcloud/mail/commit/5e1fb1c549ee5436974393f2a5a957b3094847c6))
* **l10n:** Update translations from Transifex ([0e37608](https://github.com/nextcloud/mail/commit/0e376080c9bc14146fd0b1db06472c5aa47b64ab))
* **l10n:** Update translations from Transifex ([1ad5068](https://github.com/nextcloud/mail/commit/1ad5068566ed773876a7f6c7a92baab925438fe1))
* **l10n:** Update translations from Transifex ([ebfc9c0](https://github.com/nextcloud/mail/commit/ebfc9c0b13e558e88cf7e11677fb32354931ba1d))
* **l10n:** Update translations from Transifex ([ddd3fd3](https://github.com/nextcloud/mail/commit/ddd3fd3e0318fc102dcb2dfd14e348408cda6181))
* **l10n:** Update translations from Transifex ([899046c](https://github.com/nextcloud/mail/commit/899046c5345fc682f11f2c938f1971789fe5e9fe))
* **l10n:** Update translations from Transifex ([e21d952](https://github.com/nextcloud/mail/commit/e21d9529f8659534c0645ab9b056094af1dafbcb))
* **l10n:** Update translations from Transifex ([6ee4694](https://github.com/nextcloud/mail/commit/6ee4694cad7f8605e1df3951b9e15b627c611e77))
* **l10n:** Update translations from Transifex ([8ddec2b](https://github.com/nextcloud/mail/commit/8ddec2b73fee49c931f05fc3e80fd1aa2c369c88))
* **l10n:** Update translations from Transifex ([7f67183](https://github.com/nextcloud/mail/commit/7f67183afb452d490f705124b98f3e4930c1e3dd))
* **l10n:** Update translations from Transifex ([646c18a](https://github.com/nextcloud/mail/commit/646c18a82da017dc0d1a0dc86f54015a90932e32))
* **l10n:** Update translations from Transifex ([ac1afec](https://github.com/nextcloud/mail/commit/ac1afec69835c489c4f71266d8cb66495a57ba4d))
* **l10n:** Update translations from Transifex ([31a5a3c](https://github.com/nextcloud/mail/commit/31a5a3c4e321f891470bd9b42211d8a0f9280b74))
* **l10n:** Update translations from Transifex ([d8e8c0a](https://github.com/nextcloud/mail/commit/d8e8c0a7d8b9d256faa8e76e6764ae3342970637))
* **l10n:** Update translations from Transifex ([ddb6ffb](https://github.com/nextcloud/mail/commit/ddb6ffb4754cf6290aa814e88e89738a2dd1faf3))
* **l10n:** Update translations from Transifex ([9ab75d1](https://github.com/nextcloud/mail/commit/9ab75d104a0fee24fa02aa31d216fc74b0351726))
* **l10n:** Update translations from Transifex ([497cb7e](https://github.com/nextcloud/mail/commit/497cb7e54e77cc4c675b43a25aafd57e58b66157))
* **l10n:** Update translations from Transifex ([b01ef9a](https://github.com/nextcloud/mail/commit/b01ef9ab50e6cdbf1e6a0060c20aaa9cd9ff6186))
* **l10n:** Update translations from Transifex ([5f70139](https://github.com/nextcloud/mail/commit/5f70139b99c827130cb6c2b58d1b29990eb08762))
* **l10n:** Update translations from Transifex ([8cc0405](https://github.com/nextcloud/mail/commit/8cc0405371a59dca96eafd2dc5242ddef334e53e))
* **l10n:** Update translations from Transifex ([3e67a02](https://github.com/nextcloud/mail/commit/3e67a025d0f7d17f11e84384bff2da22091f92d7))
* **l10n:** Update translations from Transifex ([2956088](https://github.com/nextcloud/mail/commit/29560884296487375d06376251ef50eb20621476))
* **l10n:** Update translations from Transifex ([2065780](https://github.com/nextcloud/mail/commit/2065780937de85c82a9fcbb4da664689687dfdff))
* **l10n:** Update translations from Transifex ([c4ddfe3](https://github.com/nextcloud/mail/commit/c4ddfe3aa011b9aec0651ee891b69aaf6ce0774e))
* **l10n:** Update translations from Transifex ([fdabd4a](https://github.com/nextcloud/mail/commit/fdabd4a217c424faf3a3a84f47fc4836af84d6a9))
* **l10n:** Update translations from Transifex ([d4f1083](https://github.com/nextcloud/mail/commit/d4f10833dc3f04b45db0027cf3c6804d2295739f))
* **l10n:** Update translations from Transifex ([1835be7](https://github.com/nextcloud/mail/commit/1835be760385d968bb3b089a454e5c668630d10d))
* **l10n:** Update translations from Transifex ([f366a5d](https://github.com/nextcloud/mail/commit/f366a5dd0fc3a308f679dfbc96876a70b2d0b081))
* **l10n:** Update translations from Transifex ([dea6367](https://github.com/nextcloud/mail/commit/dea63678030c407b81d5aaa19bfeee938a3cbdc3))
* **l10n:** Update translations from Transifex ([f559247](https://github.com/nextcloud/mail/commit/f559247a9a1f3ffc3be1ec9147a3005803796683))
* **l10n:** Update translations from Transifex ([4535685](https://github.com/nextcloud/mail/commit/4535685d63e02cb95a65db799c7d6be760f7846c))
* list layout height ([006fe78](https://github.com/nextcloud/mail/commit/006fe78cc1e666ecc57169bededb5cb2824d4514))
* load-more button alignment ([1a56aa2](https://github.com/nextcloud/mail/commit/1a56aa29f790b9e4866fd3f161729524753a469f))
* mail heading on settings shouldnt be skipped ([c34fb46](https://github.com/nextcloud/mail/commit/c34fb46e0cfbaf41a756948a8a8ac903ee5aaeeb))
* mailvelope button colour text ([5aff985](https://github.com/nextcloud/mail/commit/5aff9858bc3096ce1010fa76a448bb1e0ee1b0f1))
* make accounts property reactive ([6054a9a](https://github.com/nextcloud/mail/commit/6054a9a943dadfe177ff7418e6a1fafc078cbc40))
* make saving account settings work again ([9740e56](https://github.com/nextcloud/mail/commit/9740e5618fef1b7d51831572dfa82f56f44204fd))
* moving messages without a message id on servers without UIDPLUS ([1c8a90e](https://github.com/nextcloud/mail/commit/1c8a90ed5f526c05079efb1ffeca373bb0abb4c2))
* **outbox:** outbox do not render ([31be037](https://github.com/nextcloud/mail/commit/31be037d648adc605e7ea1ec2d16648eea297ad1))
* prevent invalid return type ([172de5e](https://github.com/nextcloud/mail/commit/172de5e3445b8be9b06ab118e9ebdf6e84a8a21c))
* recipient length is undefined ([f0b07b8](https://github.com/nextcloud/mail/commit/f0b07b88d96834c3d1ba6b1417800c3ec9ced7ac))
* remove redendant css ([afd7741](https://github.com/nextcloud/mail/commit/afd774184f731a751240cadcafcaee381180af39))
* remove source editing plugin ([070013d](https://github.com/nextcloud/mail/commit/070013dc97d053083581305182b6a45e7fcde181))
* remove unused and broken computed menu property ([2359051](https://github.com/nextcloud/mail/commit/23590514ccc7f8d1cefd6a20bbb7fae11aa6f7a7))
* rename collapse label ([b36dfb6](https://github.com/nextcloud/mail/commit/b36dfb6b474bcdc231d0ca96ebcde685cdb6842e))
* **smime:** only accept certificates and keys in file input ([9778add](https://github.com/nextcloud/mail/commit/9778addf9ce767645518c112693d5f6bd804ed46))
* **smime:** persist sign preference per alias ([4863f96](https://github.com/nextcloud/mail/commit/4863f96d3b75d792d211f9ed28f25db049e9dca2))
* text block wording / spelling ([891d4dd](https://github.com/nextcloud/mail/commit/891d4dd34b3ea102d6107220853d13bdbb711eb3))
* **uid:** switch back from unread circle to dot ([0ee8f3c](https://github.com/nextcloud/mail/commit/0ee8f3cf790b722ca49defe5856fdb7c35e0601d))
* **uid:** use outline erasor icon for clear mailbox action ([dd27fa5](https://github.com/nextcloud/mail/commit/dd27fa5cdb6c06af2cc4d47ff6131a52d3ff115f))
* **ui:** flip unread icons for envelopes ([3b6f756](https://github.com/nextcloud/mail/commit/3b6f75682ce5686a57d774f55d06215e6dd21574))
* **ui:** give file pickers a name ([a1a4ca0](https://github.com/nextcloud/mail/commit/a1a4ca0251939d03abd50becdeab23f63a92a61a))
* **ui:** go back to filled icons for selection and confirmation icons ([1adecd1](https://github.com/nextcloud/mail/commit/1adecd1bd3ab449dd38b358ae8f695ba64798045))
* **ui:** make composer link attachments icon size wider ([de6ab08](https://github.com/nextcloud/mail/commit/de6ab08dd3c3b6663872ee2c12e5e540e7c12790))
* **ui:** replace deprecated iframe resizer attribute ([d74cf2d](https://github.com/nextcloud/mail/commit/d74cf2dd7938df3842ed5e85609a37550d55a60b))
* **ui:** show only drafts with draft prefix ([edba111](https://github.com/nextcloud/mail/commit/edba1114aa1c223331776ea2f53ae330176105ec))
* **ui:** use filled/outline icon for the important flag ([20c57d9](https://github.com/nextcloud/mail/commit/20c57d9cc273b52b8d0242327f8cab1cab8a96ff))
* **ui:** use outline icon for archiving actions ([a2fb5d6](https://github.com/nextcloud/mail/commit/a2fb5d640678f3fc0f88acc910a22345abb7b46f))
* update summarizeMessages-prompt to hide any introduction ([#11278](https://github.com/nextcloud/mail/issues/11278)) ([49c83e4](https://github.com/nextcloud/mail/commit/49c83e4ba32af8b86c9644da35ec9dedfaddec33))


### Features

* add more formatting features on ckeditor ([60d0ed6](https://github.com/nextcloud/mail/commit/60d0ed637f2ac15d7af6902bd4afe23af4b13007))
* add OCS routes for mailbox and mail listing ([0b86510](https://github.com/nextcloud/mail/commit/0b86510877a97236c5f81bbad3bb3a1deb2e657c))
* Allow disabling of threaded view ([084cc67](https://github.com/nextcloud/mail/commit/084cc6768aa3f118c4b233b68b57eee5d698818d))
* change mailbox text to folder ([9287321](https://github.com/nextcloud/mail/commit/9287321f9bdf0e5ea9d50b38a0ea927b5061a9ee))
* **composer:** suggest recipients from own identities ([6fc54b4](https://github.com/nextcloud/mail/commit/6fc54b4c246ce6083fe3b5755e44eb6a134f2132))
* make message source modal larger ([e397eb3](https://github.com/nextcloud/mail/commit/e397eb385b101e8ed358f8f5fe10b965d3051c7a))
* **sieve:** create a mail filter from a message ([11b2d07](https://github.com/nextcloud/mail/commit/11b2d070f661c852dfb4f1332e062be3f226bdbe))
* start loading additional envelopes earlier ([3663164](https://github.com/nextcloud/mail/commit/36631649f354b8ff5d04cf24634de06586a067de))
* text blocks ([fcbfc63](https://github.com/nextcloud/mail/commit/fcbfc63cca57f2f6bdb0d309b428606193ddca68))
* thread list shouldnt reload when searching ([665b3dd](https://github.com/nextcloud/mail/commit/665b3dd000d244b450658fed64bc6231c1c25f25))
* **ui:** switch to outline icons where possible ([e55bf97](https://github.com/nextcloud/mail/commit/e55bf97db580a14d9b218e87cf8f2f23b1be5242))


### Performance Improvements

* cache pre-fetched mailboxes on the HTTP level ([0c4ac27](https://github.com/nextcloud/mail/commit/0c4ac2724a525aa52924233713e7f9c5b458f1d0))
* improve quota loading for accounts ([2a9b9ae](https://github.com/nextcloud/mail/commit/2a9b9aed4229ab702f08f966bd4cb3c2b7d53ea8))
* prefetch other mailboxes in the background ([2957ec5](https://github.com/nextcloud/mail/commit/2957ec50b375e19633dd6ef4e0b936f160300de1))
* reduce number of avatar requests ([9e08477](https://github.com/nextcloud/mail/commit/9e08477c5cb515edcdeed81944aca009e902b51d))



# [5.2.0-alpha.1](https://github.com/nextcloud/mail/compare/v5.0.0-dev.1...v5.2.0-alpha.1) (2025-05-20)


### Bug Fixes

* ckeditor buttons dont show up correctly ([567e8b0](https://github.com/nextcloud/mail/commit/567e8b0157793d3ae0e836331bba4ff78749cdcc))
* **composer:** handling of plain and html bodies ([58c48ad](https://github.com/nextcloud/mail/commit/58c48ad0f20ac1487dcd0cf653b0a3a52506f45c))
* define appName and app version ([1938df0](https://github.com/nextcloud/mail/commit/1938df0e62cced0244fb3ac364bbb279a86497d8))
* **deps:** Apply npm audit fix ([c73ec4d](https://github.com/nextcloud/mail/commit/c73ec4d1596571bf08ee6d3e2b19cd55efba4217))
* **deps:** bump @iframe-resizer/child from 5.4.2 to ^5.4.4 (main) ([#10981](https://github.com/nextcloud/mail/issues/10981)) ([42eaa20](https://github.com/nextcloud/mail/commit/42eaa20014667443471af4546c64b4ab5be14fd1))
* **deps:** bump @iframe-resizer/child from 5.4.4 to ^5.4.5 (main) ([#11020](https://github.com/nextcloud/mail/issues/11020)) ([a40ed7b](https://github.com/nextcloud/mail/commit/a40ed7bbcef0c6d73f8ef805122f5942031a63d3))
* **deps:** bump @iframe-resizer/child from 5.4.5 to ^5.4.6 (main) ([#11044](https://github.com/nextcloud/mail/issues/11044)) ([1059d5a](https://github.com/nextcloud/mail/commit/1059d5a241d9305d17ce7a1e6a26901c6c22f9f9))
* **deps:** bump @iframe-resizer/parent from 5.4.3 to ^5.4.4 (main) ([#10982](https://github.com/nextcloud/mail/issues/10982)) ([e6b685c](https://github.com/nextcloud/mail/commit/e6b685c35676761d1201e743804ca6418c385234))
* **deps:** bump @iframe-resizer/parent from 5.4.4 to ^5.4.5 (main) ([#11021](https://github.com/nextcloud/mail/issues/11021)) ([c9f315b](https://github.com/nextcloud/mail/commit/c9f315ba6073d98b57893d0f91a1296b118569a1))
* **deps:** bump @iframe-resizer/parent from 5.4.5 to ^5.4.6 (main) ([#11045](https://github.com/nextcloud/mail/issues/11045)) ([6d3e064](https://github.com/nextcloud/mail/commit/6d3e06430f71f097670a611402d398797f36e960))
* **deps:** bump @nextcloud/auth from 2.4.0 to ^2.5.1 (main) ([#11138](https://github.com/nextcloud/mail/issues/11138)) ([3377509](https://github.com/nextcloud/mail/commit/33775097ecf80c2ae0ef3eee89c209a24077b9d6))
* **deps:** bump @nextcloud/l10n from 3.2.0 to ^3.2.0 ([4fff529](https://github.com/nextcloud/mail/commit/4fff529156ca9c8892bb3c7dc93b230d07b92927))
* **deps:** bump @nextcloud/moment from 1.3.2 to ^1.3.4 (main) ([#11098](https://github.com/nextcloud/mail/issues/11098)) ([2df3423](https://github.com/nextcloud/mail/commit/2df3423153dc8aad40dfc9a54227f049711f58a9))
* **deps:** bump @nextcloud/vue from 8.23.1 to ^8.25.1 ([3d96e54](https://github.com/nextcloud/mail/commit/3d96e54a032a4e089aa70bdccad002246450aab9))
* **deps:** bump @nextcloud/vue from 8.25.1 to ^8.26.0 ([986ca1c](https://github.com/nextcloud/mail/commit/986ca1c273427030d1c90b020b28d72a6bd77aaf))
* **deps:** bump @nextcloud/vue from 8.26.0 to ^8.26.1 ([d66a6b0](https://github.com/nextcloud/mail/commit/d66a6b09eb906f7e7939fad6e089e7c3872e0db4))
* **deps:** bump bytestream/horde-imap-client from 2.33.5 to ^2.33.6 (main) ([#11099](https://github.com/nextcloud/mail/issues/11099)) ([ebdb084](https://github.com/nextcloud/mail/commit/ebdb084abfb774d7f18554091c659585cf6b369d))
* **deps:** bump calendar-js and timezones ([e8a79d7](https://github.com/nextcloud/mail/commit/e8a79d7b5cbf888fd242aac68468c930af382a9e))
* **deps:** bump core-js from 3.41.0 to ^3.42.0 (main) ([#11092](https://github.com/nextcloud/mail/issues/11092)) ([c0c4beb](https://github.com/nextcloud/mail/commit/c0c4bebfc0fca4153023e639d6d49ae794c2745d))
* **deps:** bump dompurify from 3.2.4 to ^3.2.5 (main) ([#11005](https://github.com/nextcloud/mail/issues/11005)) ([6a72602](https://github.com/nextcloud/mail/commit/6a726028d9cc8412d4e969c1e12fbced0ab7a1f6))
* **deps:** bump iframe-resizer from 5.3.3 to ^5.4.6 (main) ([#11093](https://github.com/nextcloud/mail/issues/11093)) ([e4f36be](https://github.com/nextcloud/mail/commit/e4f36be14c6b9d51a84f85c05ee949cf59d21abd))
* **deps:** bump jeremykendall/php-domain-parser from 6.3.1 to ^6.4.0 (main) ([#11106](https://github.com/nextcloud/mail/issues/11106)) ([aaae668](https://github.com/nextcloud/mail/commit/aaae668160421df359e699641e9f7081b8a73483))
* **deps:** bump nextcloud/kitinerary-sys from 1.0.1 to v2 ([e716eea](https://github.com/nextcloud/mail/commit/e716eeaa04ef5618b824117e54a92b4b6e6207f8))
* **deps:** bump stylelint from 16.16.0 to ^16.19.1 (main) ([#11102](https://github.com/nextcloud/mail/issues/11102)) ([eec3762](https://github.com/nextcloud/mail/commit/eec376250ee2b1a4042cb2268ae0005928b0a504))
* **deps:** pin @ckeditor/ckeditor5-dev-utils from 44.2.1 to 44.2.1 ([1684833](https://github.com/nextcloud/mail/commit/16848331e0896068e6858a863ffa77171e4edbe2))
* **deps:** update ckeditor dev utils to 44 ([22a8e56](https://github.com/nextcloud/mail/commit/22a8e56dd32edb7bf973a4b91c300e33229c9c41))
* **deps:** update vulnerable babel packages ([4c9d2c1](https://github.com/nextcloud/mail/commit/4c9d2c1de566ec41f38c71aef6c800223e48e994))
* **dns:** Update public suffix list ([19806ea](https://github.com/nextcloud/mail/commit/19806ea55be671cad2f5050f804e3be7e651ce97))
* **dns:** Update public suffix list ([495a20c](https://github.com/nextcloud/mail/commit/495a20cb6440b425cfcff96449ec20f5a0a7e51a))
* **dns:** Update public suffix list ([228c719](https://github.com/nextcloud/mail/commit/228c71973ea28c614e5e8835b0426365fe031a7a))
* don't show important or unread emails in trash ([ce2f949](https://github.com/nextcloud/mail/commit/ce2f9497f9a76c27d550a9bb9177eb4067a5eee9))
* handle recurring events and show better message to user ([a7dce92](https://github.com/nextcloud/mail/commit/a7dce926c8a649b7c980394b29b52315a96d0c65))
* **imap:** handle password decryption exception ([033433b](https://github.com/nextcloud/mail/commit/033433bc497ef14f33417ddbee93e6252578032a))
* **imip:** use default calendar if possible ([3cdd8d3](https://github.com/nextcloud/mail/commit/3cdd8d3fcf92d0764f4c94c6014348aa0cf160dc))
* **l10n:** Update translations from Transifex ([452383d](https://github.com/nextcloud/mail/commit/452383da63f708a1579fc691e4b891c14df9792a))
* **l10n:** Update translations from Transifex ([df74690](https://github.com/nextcloud/mail/commit/df746905e779c8875c00ad5b929310e5333717be))
* **l10n:** Update translations from Transifex ([6fbdad0](https://github.com/nextcloud/mail/commit/6fbdad0de9ec3c5175492a27d6f759f51aedd4a6))
* **l10n:** Update translations from Transifex ([e8d3dbf](https://github.com/nextcloud/mail/commit/e8d3dbf6e5aba9be730f8fccd97bae7bb91de959))
* **l10n:** Update translations from Transifex ([ccc4223](https://github.com/nextcloud/mail/commit/ccc422353ca91583ff63470f13c0c6c0993ef403))
* **l10n:** Update translations from Transifex ([a51a5e0](https://github.com/nextcloud/mail/commit/a51a5e0fa825e5dcae81f92a08ce7dfef053c413))
* **l10n:** Update translations from Transifex ([3de2615](https://github.com/nextcloud/mail/commit/3de2615c20d7e541b5706c2d5e221a09a4b6badf))
* **l10n:** Update translations from Transifex ([a74e4d9](https://github.com/nextcloud/mail/commit/a74e4d93b0c9e4934eb12565133faf905df0e570))
* **l10n:** Update translations from Transifex ([6c19578](https://github.com/nextcloud/mail/commit/6c195780892e916c360a07fd191ad1196e4878bf))
* **l10n:** Update translations from Transifex ([0874560](https://github.com/nextcloud/mail/commit/08745605bbaa978259473cdccc5d3769d760b341))
* **l10n:** Update translations from Transifex ([7bbcb29](https://github.com/nextcloud/mail/commit/7bbcb294612776ee56f685335b2376f0f682bc20))
* **l10n:** Update translations from Transifex ([bae559f](https://github.com/nextcloud/mail/commit/bae559f86be5e14a01803ab14fd4e3d8620bb93c))
* **l10n:** Update translations from Transifex ([20710d4](https://github.com/nextcloud/mail/commit/20710d41abedcf8a3a3fc0e05fd1a1fcfd1cb3a1))
* **l10n:** Update translations from Transifex ([df20def](https://github.com/nextcloud/mail/commit/df20def233fe29f47a2a9f1a190a56a047ac88be))
* **l10n:** Update translations from Transifex ([d07aed4](https://github.com/nextcloud/mail/commit/d07aed4ef3323e63d52b38eeb8caa429998d6ca1))
* **l10n:** Update translations from Transifex ([ecbb3da](https://github.com/nextcloud/mail/commit/ecbb3dadf5ec8618e5dd539b2c229611c6a87a7f))
* **l10n:** Update translations from Transifex ([cfce105](https://github.com/nextcloud/mail/commit/cfce1058c549eacb5b88f2baaaadc8dd37c8c35a))
* **l10n:** Update translations from Transifex ([82fabe2](https://github.com/nextcloud/mail/commit/82fabe2fb5b1df86e12f9b7ac5c7b5df8a421fe0))
* **l10n:** Update translations from Transifex ([a445ac0](https://github.com/nextcloud/mail/commit/a445ac09c8bdf5ae58e8a3ee9f6a4eb07b923159))
* **l10n:** Update translations from Transifex ([c96ec6e](https://github.com/nextcloud/mail/commit/c96ec6e3fd719734c51430a42a680dbb7dc1b279))
* **l10n:** Update translations from Transifex ([c59cf84](https://github.com/nextcloud/mail/commit/c59cf8449f9cef249443fcc911acb531bb386f0f))
* **l10n:** Update translations from Transifex ([49fbc16](https://github.com/nextcloud/mail/commit/49fbc16089325d4a549a4a20e7c6f9a98c5dc1e4))
* **l10n:** Update translations from Transifex ([a59c212](https://github.com/nextcloud/mail/commit/a59c212ebf9905bc10b12f706e1d096cc080e18d))
* **l10n:** Update translations from Transifex ([fece38e](https://github.com/nextcloud/mail/commit/fece38e43091817273dbdfcfb75214e005fbed3f))
* **l10n:** Update translations from Transifex ([abf1c6b](https://github.com/nextcloud/mail/commit/abf1c6b2b30939dc2ea742ae81653e537c336485))
* **l10n:** Update translations from Transifex ([4a35bdd](https://github.com/nextcloud/mail/commit/4a35bdd379f1459228a47611ea0e03a37d28f41d))
* **l10n:** Update translations from Transifex ([8a205d0](https://github.com/nextcloud/mail/commit/8a205d087885f74f7af092bf45d6e2d2d9ddc669))
* **l10n:** Update translations from Transifex ([39faeeb](https://github.com/nextcloud/mail/commit/39faeebe71789e0c7babe62cad072d439e6e1622))
* **l10n:** Update translations from Transifex ([835327e](https://github.com/nextcloud/mail/commit/835327eaa4b4fa33a060fcb8a2e760f36c7e0335))
* mark envelope as unseen via shortcut ([35f1d1d](https://github.com/nextcloud/mail/commit/35f1d1dacada93a1198b82b3e32128467cfa45d2))
* **mime:** ignore HTML parsing errors consistently ([0b682eb](https://github.com/nextcloud/mail/commit/0b682eb1ee1d5b61d818f478c4e457dd5391c3f7))
* moving nested mailboxes ([41f3378](https://github.com/nextcloud/mail/commit/41f3378cbc6c2f10a6716e8d8f75eee2f3a5a878))
* patchAccountiMutation is not defined ([a33f3b7](https://github.com/nextcloud/mail/commit/a33f3b7bdb085f0c9d8f14a1afcad7bead4858fa))
* **phishing:** strip exactly 1 character from the end of a link string to remove brackets ([c646917](https://github.com/nextcloud/mail/commit/c64691795b497a1ab0961d4c7e9830153be43b2a))
* prevent dragging mailboxes ([7b69ed3](https://github.com/nextcloud/mail/commit/7b69ed338b500233eb7f830a972b964c774977f0))
* preview enhancement process job does not process messages ([680b90d](https://github.com/nextcloud/mail/commit/680b90dc7d5c7843f2755a9e60722eecc042f46d))
* show submailboxes for filtering ([4874ee4](https://github.com/nextcloud/mail/commit/4874ee4bf7f3192e7dc98ee9165773d74e894c32))
* show warning when creating a mailbox fails ([ecc47e0](https://github.com/nextcloud/mail/commit/ecc47e05331204f07e6ed8d4dc62eca1c55e6922))
* **smime:** handle encoding properly when signing and encrypting ([f12ffe5](https://github.com/nextcloud/mail/commit/f12ffe50a6ebae6501d9aa798fb3959884693755))
* **smime:** use proper binary encoding when signing messages ([646bdae](https://github.com/nextcloud/mail/commit/646bdae4ae7373783069eb6d83fa2c73d22f9ea5))
* **ui:** handle error when saving email attachments to Files ([e4a625c](https://github.com/nextcloud/mail/commit/e4a625c459757f9622e0e31ab369ec10732f545d))
* Undefined array key issue ([00e65cf](https://github.com/nextcloud/mail/commit/00e65cf8d8c167693662d3c7a9774988ae8f6cfe))
* use alias name for from header ([c7a1724](https://github.com/nextcloud/mail/commit/c7a17248fd33d21cb745eda46b400faa24be2cb6))


### Features

* close modal on send ([073038d](https://github.com/nextcloud/mail/commit/073038dd4bb79c654e64167bd93416af908b4337))
* enable account debugging for sieve ([3a9385e](https://github.com/nextcloud/mail/commit/3a9385e058d614e59dd56cb1dfdae64a7fac412c))
* per account imap and smtp debugging ([95a96c5](https://github.com/nextcloud/mail/commit/95a96c51ea77244bb9a946a9a91a554e4907ac8f))


### Performance Improvements

* don't show skeleton for cached mailboxes ([d5b5ae5](https://github.com/nextcloud/mail/commit/d5b5ae5eb0b05b41be6656edebc9707b616d5974))
* **imap:** avoid double login during mailbox sync ([221404a](https://github.com/nextcloud/mail/commit/221404a4108f09d3314535e3dcab80d046a01d7d))
* reuse a single imap client for the whole send chain ([01ea8be](https://github.com/nextcloud/mail/commit/01ea8bed7188145b713dbab198fc974f8f20876b))
* skip message skeleton if it is cached ([cd2603d](https://github.com/nextcloud/mail/commit/cd2603d7610c883785acca620fde2703668b0c8d))



# [5.1.0-dev.1](https://github.com/nextcloud/mail/compare/v4.2.0-beta4...v5.1.0-dev.1) (2025-03-26)


### Bug Fixes

* **db:** Do not JOIN recipients when fetching the latest messages ([b6e5255](https://github.com/nextcloud/mail/commit/b6e52559fa1fec5eee700cd4a53d57f7390f1538))
* **deps:** bump @iframe-resizer/child from 5.3.3 to ^5.4.2 (main) ([#10955](https://github.com/nextcloud/mail/issues/10955)) ([187a963](https://github.com/nextcloud/mail/commit/187a963720946c3ddfd734507efd1f9601c216c4))
* **deps:** bump @iframe-resizer/parent from 5.3.3 to ^5.4.3 (main) ([#10956](https://github.com/nextcloud/mail/issues/10956)) ([b9a7373](https://github.com/nextcloud/mail/commit/b9a73732f10d9bf883c006b00a9fc6c55c0b5780))
* **deps:** bump @nextcloud/cdav-library from 1.5.2 to ^1.5.3 (main) ([#10926](https://github.com/nextcloud/mail/issues/10926)) ([9d384ce](https://github.com/nextcloud/mail/commit/9d384ce3b9e665b1b9e3f0c4167758ed955c5905))
* **deps:** bump sabberworm/php-css-parser from 8.7.0 to ^8.8.0 (main) ([#10927](https://github.com/nextcloud/mail/issues/10927)) ([998aad8](https://github.com/nextcloud/mail/commit/998aad8167e5eeeb0f8bbaab8379d2a2318f9156))
* **dns:** Update public suffix list ([0d2f328](https://github.com/nextcloud/mail/commit/0d2f32877025dd52b16aa06e99f4494c90ce7d89))
* dont summerize empty messages ([24f44f4](https://github.com/nextcloud/mail/commit/24f44f48a8e0af3a26ad90cd038901da0ca8b9da))
* **imap:** Avoid OOM when syncing sparse mailboxes ([4d288d1](https://github.com/nextcloud/mail/commit/4d288d1096bc8cec4ff2cde38735d09b6eab922c))
* multiselect when you hold shift ([1e40683](https://github.com/nextcloud/mail/commit/1e40683ec09b02b0269d73fe2d0236691335b8cf))
* printing email threads and singular emails ([3b22ed5](https://github.com/nextcloud/mail/commit/3b22ed5752c0065c50643eb8591661f41b06df65))
* translation strings in printing feature ([#10944](https://github.com/nextcloud/mail/issues/10944)) ([b293310](https://github.com/nextcloud/mail/commit/b29331032977013e62cae510d531338922703037))


### Features

* **deps:** Add PHP8.4 support ([9ce0e6d](https://github.com/nextcloud/mail/commit/9ce0e6d5923ebbcf7dac6f2423d18f172b0d6bb8))
* **deps:** Add PHP8.4 support ([eb75307](https://github.com/nextcloud/mail/commit/eb753074fa5e6b8efd2bac2366fc3336e597984d))
* save the composer state per account ([b19b265](https://github.com/nextcloud/mail/commit/b19b2656a4e18871d77383fd438373adf4b0165d))



# [5.1.0-dev.1](https://github.com/nextcloud/mail/compare/v4.2.0-beta4...v5.1.0-dev.1) (2025-03-26)


### Bug Fixes

* add title for composer actions ([d8095ff](https://github.com/nextcloud/mail/commit/d8095ffbc1f4f9987a939b51001b53a0777e3cd7))
* Adjust TaskProcessingListener ([4ee353b](https://github.com/nextcloud/mail/commit/4ee353bea1476e2f9aeaacd5746dd7529efc0ca5))
* Adjust TaskProcessingListener Again ([f0758c8](https://github.com/nextcloud/mail/commit/f0758c8ee6c9c9813abcc8eb54f6d912063da868))
* allow to send attachment without setting disposition ([5fe5275](https://github.com/nextcloud/mail/commit/5fe5275c8b8b5ea648b39e346b0e1b88693e814b))
* apostrophe issue ([032a0bf](https://github.com/nextcloud/mail/commit/032a0bf02617df793542156a0c1ded805b61d08b))
* better help text when sieve is not enabled ([a7177b3](https://github.com/nextcloud/mail/commit/a7177b32fa882dcea0bb3ac2f015cfc8d8594073))
* change status code from 404 to 204 for missing avatars ([92bf4ef](https://github.com/nextcloud/mail/commit/92bf4ef422c3d4fcdde0e3538dd81e020b008346))
* **CKEditor:** show mentions ([974e964](https://github.com/nextcloud/mail/commit/974e96437796c6ba9f1c5c40886a2357f2b39f96))
* **db:** Allow long references ([3814786](https://github.com/nextcloud/mail/commit/38147868b63719c666ba6dea05b9f55deef91c46))
* **db:** Catch message IDs that are too long ([147d694](https://github.com/nextcloud/mail/commit/147d69436a56ee645880575cbaf0a458096d038c))
* decoding preview texts ([945b4a2](https://github.com/nextcloud/mail/commit/945b4a2b3156ce13b4dc8c7fd4f86a121146a6c1))
* deprecation warning ([9e6fd29](https://github.com/nextcloud/mail/commit/9e6fd2931d9c77e62658f2e491d963f663cfc622))
* **deps:** bump @nextcloud/files from 3.10.1 to ^3.10.2 (main) ([#10789](https://github.com/nextcloud/mail/issues/10789)) ([93f5fa1](https://github.com/nextcloud/mail/commit/93f5fa11823140870f6ce6b472d158a9b9628124))
* **deps:** bump @nextcloud/moment from 1.3.2 to ^1.3.2 (main) ([#10595](https://github.com/nextcloud/mail/issues/10595)) ([77cf0ed](https://github.com/nextcloud/mail/commit/77cf0ed65e1f9b8b350b0ea06bbf1b57e690b897))
* **deps:** bump @nextcloud/vue from 8.22.0 to ^8.23.1 ([7ab0d99](https://github.com/nextcloud/mail/commit/7ab0d996aee86ebb342cc0d32913191d59b11095))
* **deps:** bump @pinia/testing from 0.1.7 to ^0.1.7 ([354d684](https://github.com/nextcloud/mail/commit/354d684e2ae3411b577178c613ce3a7d6fe7e3ef))
* **deps:** bump address-rfc2822 from 2.2.2 to ^2.2.3 (main) ([#10597](https://github.com/nextcloud/mail/issues/10597)) ([d2d654d](https://github.com/nextcloud/mail/commit/d2d654d6dd18333610a3ba5e5f8df29d23c441e0))
* **deps:** bump bytestream/horde-imap-client from 2.33.3 to ^2.33.4 (main) ([#10598](https://github.com/nextcloud/mail/issues/10598)) ([54150fd](https://github.com/nextcloud/mail/commit/54150fd0df374a258c19b0193781f48e82bd056c))
* **deps:** bump bytestream/horde-imap-client from 2.33.4 to ^2.33.5 (main) ([#10828](https://github.com/nextcloud/mail/issues/10828)) ([984b3bf](https://github.com/nextcloud/mail/commit/984b3bf6d8e139f106c51840ab5489714ddf7a81))
* **deps:** Bump ckeditor from 38.1.1 t0 39.0.2 ([0aee4df](https://github.com/nextcloud/mail/commit/0aee4dfd312620a3a197fa0787379f4cfb4031dc))
* **deps:** bump ckeditor from v40 to v41 ([f7dac82](https://github.com/nextcloud/mail/commit/f7dac82d0dd6631d1f7f1ddabac0371e6a686b5a))
* **deps:** bump ckeditor v41 to v43 ([5482184](https://github.com/nextcloud/mail/commit/5482184cd6c77060c19dcfdf1b49134f53fabf7b))
* **deps:** bump ckeditor v43 to latest ([89d5a21](https://github.com/nextcloud/mail/commit/89d5a210ccdbe07dde8547cc766d5be42ae4547f))
* **deps:** bump core-js from 3.39.0 to ^3.40.0 (main) ([#10623](https://github.com/nextcloud/mail/issues/10623)) ([f8d8b04](https://github.com/nextcloud/mail/commit/f8d8b040b0bc70ed6c7e369fb6cb5d329ab20b28))
* **deps:** bump core-js from 3.40.0 to ^3.41.0 (main) ([#10819](https://github.com/nextcloud/mail/issues/10819)) ([e6bafb3](https://github.com/nextcloud/mail/commit/e6bafb371adac9e48f5443a812a91859b1125f99))
* **deps:** bump dompurify from 3.2.3 to ^3.2.3 (main) ([#10618](https://github.com/nextcloud/mail/issues/10618)) ([7f28b26](https://github.com/nextcloud/mail/commit/7f28b267f5727e92a754eeadec5302bca3a413b0))
* **deps:** bump dompurify from 3.2.3 to v3.2.4 (main) ([#10702](https://github.com/nextcloud/mail/issues/10702)) ([26f784f](https://github.com/nextcloud/mail/commit/26f784ff20ae107cdc5a29a310314ea4b2e96455))
* **deps:** bump dompurify from 3.2.4 to ^3.2.4 (main) ([#10790](https://github.com/nextcloud/mail/issues/10790)) ([58d636c](https://github.com/nextcloud/mail/commit/58d636c26f40ae77bf2bd99276dfd0167448199a))
* **deps:** bump pinia from 2.3.0 to ^2.3.1 (main) ([#10619](https://github.com/nextcloud/mail/issues/10619)) ([18c6354](https://github.com/nextcloud/mail/commit/18c6354b9214d9e74c028d911231c8ffac78ae85))
* **deps:** bump psr/log from 3.0.2 to ^3.0.2 (main) ([#10806](https://github.com/nextcloud/mail/issues/10806)) ([629cb59](https://github.com/nextcloud/mail/commit/629cb59f7204d21c3f6c1bcca139f844916695be))
* **deps:** bump stylelint from 16.11.0 to ^16.15.0 (main) ([#10820](https://github.com/nextcloud/mail/issues/10820)) ([e8371d3](https://github.com/nextcloud/mail/commit/e8371d3faa11966de99e3d0fb61096473163a72b))
* **deps:** bump stylelint from 16.15.0 to ^16.16.0 (main) ([#10908](https://github.com/nextcloud/mail/issues/10908)) ([9d66ff5](https://github.com/nextcloud/mail/commit/9d66ff53cd49521768f52e64545575188027b414))
* **deps:** Do not ship psr/log ([2f8f9bd](https://github.com/nextcloud/mail/commit/2f8f9bdbd9ec6c40fd8fe26e340da9279d74097f))
* detect imip messages from outlook.com ([b965355](https://github.com/nextcloud/mail/commit/b96535569a5ffdf59292f8032896f4e5e5662f4c))
* **dns:** Update public suffix list ([76cc21f](https://github.com/nextcloud/mail/commit/76cc21f94b2af56064341774f2612325dd171647))
* **dns:** Update public suffix list ([692512b](https://github.com/nextcloud/mail/commit/692512bf8f0994985c552c70e254dd301f947411))
* **dns:** Update public suffix list ([e981844](https://github.com/nextcloud/mail/commit/e981844ec685867fccb35fe2075e9794c40a9d67))
* go back warining discards the reply text ([72d6a53](https://github.com/nextcloud/mail/commit/72d6a532be1dd2852612a194801f2654257206de))
* handle 204 response ([0014941](https://github.com/nextcloud/mail/commit/0014941d48c199ced1d23bdca05fb09af4c6e572))
* handle utf-8 strings correctly in the link detection ([d219cee](https://github.com/nextcloud/mail/commit/d219cee47b6619e27300b8ce3238b834ea946e3b))
* harden phishing detection against missing and malformed headers ([f8338e6](https://github.com/nextcloud/mail/commit/f8338e6fa6520b5d13823af38c0be704d141627c))
* html5 errors ([fb4fae1](https://github.com/nextcloud/mail/commit/fb4fae1863ccea0aec70bd187748b02710f4bac0))
* **imap:** Sync mailboxes without a status ([2317686](https://github.com/nextcloud/mail/commit/2317686c91a4ec85d7e7b63914b89934cb176bf3))
* import for getTimezoneManager ([18589f7](https://github.com/nextcloud/mail/commit/18589f703ca24cbbd39d14abe972805b7d73bb1f))
* **mention:** Do not force SAB ([bad5a00](https://github.com/nextcloud/mail/commit/bad5a00ac570ec6af41bf531acf8a78adf96ede9))
* **message-summary:** respect admin config ([a7434c4](https://github.com/nextcloud/mail/commit/a7434c40ec59ef928c5baaebdd77cd51bcad0b6a))
* messagen content escaping message element ([8089ccb](https://github.com/nextcloud/mail/commit/8089ccb0f3915d57520458ecf0ce8729341cfbd4))
* migrate preferences to initial state ([0cfce5c](https://github.com/nextcloud/mail/commit/0cfce5ce991eb830d3953d870b957ac616d012cb))
* **migration:** make misc migrations idempotent ([d856a60](https://github.com/nextcloud/mail/commit/d856a6005c453e2cd91666941897aed3ca9cbf33))
* outbox message not being cleared after sending ([93a5c5a](https://github.com/nextcloud/mail/commit/93a5c5a1f7b5aa32a7269ff5f4a83fd0c5aa6ea2))
* **phishing:** Do not force the SAB ([78c2c4c](https://github.com/nextcloud/mail/commit/78c2c4cdcc08e1440a8c1b5e1073f99037ef2b4b))
* **phishing:** Uninitialized string offset error ([fdbbc62](https://github.com/nextcloud/mail/commit/fdbbc623637f94a326f1b90166f54be8d176d792))
* recipient label should not contain email address ([3a0ab5a](https://github.com/nextcloud/mail/commit/3a0ab5a1f131a4ae039dd43da84793f8edfff9b1))
* reloading recipeint info when you expand and collapse the composer ([9b213ec](https://github.com/nextcloud/mail/commit/9b213ecb7a85ec22856faf345bbd582bca43c5e3))
* remove photo property from groups integration ([66ddbd3](https://github.com/nextcloud/mail/commit/66ddbd32d9deb88d46f8e7afbd9949107ed74f06))
* reset filter does not work ([f0e847b](https://github.com/nextcloud/mail/commit/f0e847bb47d993ce1c7cfa2b00898da14aac36fb))
* shorten ai summaries to fit in message list better ([b28777c](https://github.com/nextcloud/mail/commit/b28777c4d49abbcec62e8a5b4fbe0c2170c51e8c))
* show the email address as subname ([0b50b3a](https://github.com/nextcloud/mail/commit/0b50b3abde5f600e905d9386c4a1b4c091e95409))
* **summarizeMessages:** use TextToText ([40ab10f](https://github.com/nextcloud/mail/commit/40ab10fc71eeadc30f0c3d2fcc3f6fd18d9551d9))
* **Thread:** add error message for emails not able to be opened ([691c33e](https://github.com/nextcloud/mail/commit/691c33e687fced93cda00dc926c2dbb316385990))
* throwing errors in ai intergration frontend service ([d8e074c](https://github.com/nextcloud/mail/commit/d8e074c75a43f41867a9ed4595a59883a60a7ff8))
* user must scroll to view most recent message in thread ([23a544b](https://github.com/nextcloud/mail/commit/23a544bc60c4d020a783ea303f0703985e913414))


### Features

* add warning when the message has no subject ([7eea2ac](https://github.com/nextcloud/mail/commit/7eea2ac3fce6da478dceef706148ce361dd0724c))
* check connection performance of mail service ([800e964](https://github.com/nextcloud/mail/commit/800e964c110e38411c1d7478f43abec2b54934c6))
* **deps:** Add Nextcloud 32 support ([2c026a0](https://github.com/nextcloud/mail/commit/2c026a0af96e9645198caa356b790926becfffb2))
* **ocs:** list accounts and aliases of current user ([8122306](https://github.com/nextcloud/mail/commit/812230641b07d8de68985e222a7c0e2e6b726c7d))
* save the composer state per account ([b19b265](https://github.com/nextcloud/mail/commit/b19b2656a4e18871d77383fd438373adf4b0165d))
* setup check for mail transport php-mail ([d24a009](https://github.com/nextcloud/mail/commit/d24a0090a3571961b2029a99508c13c3980afae1))



# [4.2.0-beta3](https://github.com/nextcloud/mail/compare/v4.2.0-beta1...v4.2.0-beta3) (2025-01-16)


### Bug Fixes

* add ability to send alternate text (html and plain) ([3165f07](https://github.com/nextcloud/mail/commit/3165f07ffbb8fcd7f1d6feeacede0530641ce6b0))
* **deps:** bump @nextcloud/files from 3.10.1 to ^3.10.1 (main) ([#10566](https://github.com/nextcloud/mail/issues/10566)) ([44b0c76](https://github.com/nextcloud/mail/commit/44b0c765bd5678d71d22aa5ee4b7f7c4d78fc5bc))
* **deps:** bump @nextcloud/l10n from 2.2.0 to v3 ([280b73b](https://github.com/nextcloud/mail/commit/280b73bedd386092b09743067925506d06e3b5e1))
* **deps:** bump @nextcloud/logger from 2.7.0 to v3 ([b72df2e](https://github.com/nextcloud/mail/commit/b72df2ec322eca7dbd58676be2c5b32035ab0b0d))
* **dns:** Update public suffix list ([63f9e66](https://github.com/nextcloud/mail/commit/63f9e66a9878f28ed337e04a64aae12bbc68c782))
* **translationService:** correct API reading ([19baf3e](https://github.com/nextcloud/mail/commit/19baf3e8b6191a4d39e1cf21f79c8718a5a025c9))



# [4.2.0-beta1](https://github.com/nextcloud/mail/compare/v4.2.0-alpha2...v4.2.0-beta1) (2025-01-14)


### Bug Fixes

* **deps:** Apply npm audit fix ([879476b](https://github.com/nextcloud/mail/commit/879476b228b6ca8830e4715f7afd04a294cf7006))
* **deps:** Apply npm audit fix ([f4eaffb](https://github.com/nextcloud/mail/commit/f4eaffbfde5ebfe6724cfe8498cb157de126ce41))
* **deps:** bump @nextcloud/vue from 8.22.0 to ^8.22.0 ([1c577e4](https://github.com/nextcloud/mail/commit/1c577e48eacc2206ea8cee427b9336fe2ea4e1b2))
* empty content position ([bd9de95](https://github.com/nextcloud/mail/commit/bd9de953253505de1a13ec4493f7211752e98dc4))
* Restrict allowed JSON response HTTP codes ([5620710](https://github.com/nextcloud/mail/commit/56207107a75947be74188779c1f6bd0bbd5958d9))


### Features

* Add translation capabilities to mail ([638ecc5](https://github.com/nextcloud/mail/commit/638ecc5df4a7d63a7b76e0abd1721a895bd80146))


### Performance Improvements

* **ui:** Load avatar URLs with low priority ([23551cf](https://github.com/nextcloud/mail/commit/23551cf8a8bd9a4986987c13e4903793bb63e2b7))



# [4.2.0-alpha1](https://github.com/nextcloud/mail/compare/v4.0.0-beta2...v4.2.0-alpha1) (2025-01-03)


### Bug Fixes

* accept avatars with image/vnd.microsoft.icon mime types ([d6cf286](https://github.com/nextcloud/mail/commit/d6cf286531011d087344e5586c52be98a575fd73))
* **AccountForm:** RTL support ([c4dd175](https://github.com/nextcloud/mail/commit/c4dd175f77cdaa6c276d1a67badceb4f1698ed38))
* add null check for sender in imipservice ([2885f62](https://github.com/nextcloud/mail/commit/2885f62f36773d090d839368cc1ed28a92c122e7))
* **avatar:** Use Nextcloud HTTP client for favicons ([eee2d6a](https://github.com/nextcloud/mail/commit/eee2d6a23bc65a8d687c8eb5eba8f59688492fb9))
* Center envelope header avatar ([1324d1e](https://github.com/nextcloud/mail/commit/1324d1e98fbd1d3e697f511fc027dc4631f96301))
* CKEditor translations ([22415b0](https://github.com/nextcloud/mail/commit/22415b020db15084db5c6f51c72e0e617f851e5f))
* **Composer:** rtl support ([e16a6e1](https://github.com/nextcloud/mail/commit/e16a6e11749db28db11f4e04237adabea951891f))
* **contactsintegration:** Limit number of matches ([ada36b8](https://github.com/nextcloud/mail/commit/ada36b8e804e51d39ff439965e579f949c4f6fd8))
* **contactsintegration:** Limit number of search results ([b02921e](https://github.com/nextcloud/mail/commit/b02921e5ec724cb3de0b50e520ca780be703c42e))
* create mailbox doesnt reset after saving ([e7da6c7](https://github.com/nextcloud/mail/commit/e7da6c7f9ff3b6f7cc89531e1595e7ebfdb91481))
* **deps:** Apply npm audit fix ([91bbac9](https://github.com/nextcloud/mail/commit/91bbac944db78776bc98b2b28c8b35fb0e382b00))
* **deps:** Apply npm audit fix ([a77c8e0](https://github.com/nextcloud/mail/commit/a77c8e0a7ee25c64e97ae71383472a757476ad14))
* **deps:** Apply npm audit fix ([40c782b](https://github.com/nextcloud/mail/commit/40c782bf3114e4e3f4ca0b0ddce766ff90aebc9a))
* **deps:** Apply npm audit fix ([dcd3c37](https://github.com/nextcloud/mail/commit/dcd3c3725e01c1353a4e8c31f4bd2410ab3452d5))
* **deps:** Apply npm audit fix ([1c67e7d](https://github.com/nextcloud/mail/commit/1c67e7d93387089666bdc4cbc98ec5f391a12925))
* **deps:** Apply npm audit fix ([84a6de9](https://github.com/nextcloud/mail/commit/84a6de9472a62db5200fb5e46c337a8a29840f87))
* **deps:** bump @nextcloud/auth from 2.3.0 to ^2.4.0 ([8a8f6d4](https://github.com/nextcloud/mail/commit/8a8f6d4b9e55798caa9d44f497c231ba6b3afa04))
* **deps:** bump @nextcloud/axios from 2.5.0 to ^2.5.1 (main) ([#10212](https://github.com/nextcloud/mail/issues/10212)) ([cfbda53](https://github.com/nextcloud/mail/commit/cfbda53f7c71dd799c5e0bae8ff654d181278e95))
* **deps:** bump @nextcloud/cdav-library from 1.5.1 to ^1.5.2 (main) ([#10265](https://github.com/nextcloud/mail/issues/10265)) ([e3ad554](https://github.com/nextcloud/mail/commit/e3ad55408648f12843a44098363d28205020c156))
* **deps:** bump @nextcloud/dialogs from 5.3.6 to ^5.3.7 (main) ([#10061](https://github.com/nextcloud/mail/issues/10061)) ([c1965b1](https://github.com/nextcloud/mail/commit/c1965b19e1b2106221ff19e9fd480183297a9412))
* **deps:** bump @nextcloud/dialogs from 5.3.8 to ^5.3.8 (main) ([#10354](https://github.com/nextcloud/mail/issues/10354)) ([066dda1](https://github.com/nextcloud/mail/commit/066dda15dbe2c50ea25682b860221598ecae6658))
* **deps:** bump @nextcloud/files from 3.9.0 to ^3.9.0 (main) ([#10213](https://github.com/nextcloud/mail/issues/10213)) ([42816ed](https://github.com/nextcloud/mail/commit/42816ed37c4475856e137c435446cfd3d11a9978))
* **deps:** bump @nextcloud/files from 3.9.1 to ^3.10.0 (main) ([#10375](https://github.com/nextcloud/mail/issues/10375)) ([30a9617](https://github.com/nextcloud/mail/commit/30a96176b5160e8b00c645bc2ec05f438548c83b))
* **deps:** bump @nextcloud/files from 3.9.1 to ^3.9.1 (main) ([#10303](https://github.com/nextcloud/mail/issues/10303)) ([a03b721](https://github.com/nextcloud/mail/commit/a03b72138cf7c02b08e4a31771a19da5aa10e4e9))
* **deps:** bump @nextcloud/vue from 8.16.0 to ^8.17.1 ([397ed27](https://github.com/nextcloud/mail/commit/397ed272d89eb04ec08e2c59476c59e35744fb8a))
* **deps:** bump @nextcloud/vue from 8.18.0 to ^8.19.0 ([cf62083](https://github.com/nextcloud/mail/commit/cf6208310c94b5171f274a2746b6922044ed28ec))
* **deps:** bump @nextcloud/vue from 8.19.0 to ^8.20.0 ([b52df89](https://github.com/nextcloud/mail/commit/b52df895ef03086cca566adc042c777e9340d28d))
* **deps:** bump arthurhoaro/favicon from 2.0.0 to ^2.0.1 (main) ([#10304](https://github.com/nextcloud/mail/issues/10304)) ([a8976cc](https://github.com/nextcloud/mail/commit/a8976cc8f01032c9a8cc2c2c01b613d758794979))
* **deps:** bump bytestream/horde-imap-client from 2.33.2 to ^2.33.3 (main) ([#10335](https://github.com/nextcloud/mail/issues/10335)) ([9c43e51](https://github.com/nextcloud/mail/commit/9c43e5195f9278fe05513559c3f37cd7229f638b))
* **deps:** bump bytestream/horde-stream from 1.7.1 to ^1.7.2 (main) ([#10336](https://github.com/nextcloud/mail/issues/10336)) ([72ff480](https://github.com/nextcloud/mail/commit/72ff4801669708fef3d9155e8ed75892cfd9bfdd))
* **deps:** bump bytestream/horde-util from 2.7.0 to ^2.8.0 (main) ([#10266](https://github.com/nextcloud/mail/issues/10266)) ([dea3c67](https://github.com/nextcloud/mail/commit/dea3c677e130098b7fbb8a90b6ed03d2f822f0a3))
* **deps:** bump cerdic/css-tidy from 2.1.0 to v2.2.1 (main) ([#10401](https://github.com/nextcloud/mail/issues/10401)) ([6168da8](https://github.com/nextcloud/mail/commit/6168da8c3c2ff64690242a3efdba0e585967214f))
* **deps:** bump dompurify from 3.1.6 to ^3.1.7 (main) ([#10239](https://github.com/nextcloud/mail/issues/10239)) ([b6f3726](https://github.com/nextcloud/mail/commit/b6f3726157f7e07d4c05c72bbf52af8f68a66c1b))
* **deps:** bump dompurify from 3.1.7 to ^3.2.1 (main) ([#10402](https://github.com/nextcloud/mail/issues/10402)) ([4ef5e62](https://github.com/nextcloud/mail/commit/4ef5e624374082cb05d8a409227bc366c3b34692))
* **deps:** bump ezyang/htmlpurifier from 4.17.0 to v4.18.0 (main) ([#10414](https://github.com/nextcloud/mail/issues/10414)) ([d7afc16](https://github.com/nextcloud/mail/commit/d7afc16198b2c61a08b692f302fb9ccc71cd37fe))
* **deps:** bump jeremykendall/php-domain-parser from 6.3.0 to ^6.3.1 (main) ([#10372](https://github.com/nextcloud/mail/issues/10372)) ([5734a9e](https://github.com/nextcloud/mail/commit/5734a9e466852ce8bd0f57bf9d2bedad09e61f96))
* **deps:** bump nextcloud/openapi-extractor from 1.0.0 to ^1.0.1 (main) ([#10256](https://github.com/nextcloud/mail/issues/10256)) ([2bd6c4f](https://github.com/nextcloud/mail/commit/2bd6c4fa8714059f856e252f300de4142c4f74a4))
* **deps:** bump pinia from 2.2.0 to ^2.2.3 (main) ([#10028](https://github.com/nextcloud/mail/issues/10028)) ([5f851f1](https://github.com/nextcloud/mail/commit/5f851f1ab0401b1d5904ff976838586684513704))
* **deps:** bump pinia from 2.2.3 to ^2.2.4 ([0439f04](https://github.com/nextcloud/mail/commit/0439f046eea92be97f67310a33b8dbce45d2d47b))
* **deps:** bump pinia from 2.2.4 to ^2.2.5 (main) ([#10305](https://github.com/nextcloud/mail/issues/10305)) ([5084d6e](https://github.com/nextcloud/mail/commit/5084d6ef5356e8d13016b20c5ecaf594b269a8b3))
* **deps:** bump pinia from 2.2.5 to ^2.2.6 (main) ([#10373](https://github.com/nextcloud/mail/issues/10373)) ([828b5cb](https://github.com/nextcloud/mail/commit/828b5cbd960de0d7dbc0a4f8e248a8c0428b3462))
* **deps:** bump rubix/ml from 2.5.0 to v2.5.1 (main) ([#10096](https://github.com/nextcloud/mail/issues/10096)) ([45dc3f4](https://github.com/nextcloud/mail/commit/45dc3f41c163574584f36166f17ca76a7ae7b926))
* **deps:** bump rubix/ml from 2.5.1 to v2.5.2 (main) ([#10374](https://github.com/nextcloud/mail/issues/10374)) ([62a0f24](https://github.com/nextcloud/mail/commit/62a0f24a80f9a21e4655e95ce148f76662e75dd4))
* **deps:** bump sabberworm/php-css-parser from 8.6.0 to ^8.7.0 (main) ([#10306](https://github.com/nextcloud/mail/issues/10306)) ([15b9cba](https://github.com/nextcloud/mail/commit/15b9cbab6f1749fc2b5c00502258259672cddd53))
* **deps:** bump stylelint from 16.3.1 to ^16.10.0 (main) ([#10284](https://github.com/nextcloud/mail/issues/10284)) ([b895441](https://github.com/nextcloud/mail/commit/b89544189022c8b49b10df3d25a37a44a9fad620))
* **deps:** bump vue-material-design-icons from 5.3.0 to ^5.3.1 ([371ce44](https://github.com/nextcloud/mail/commit/371ce44ac6e21fe99e64ca740074d76f155249e9))
* **deps:** bump webdav from 4.11.3 to v4.11.4 (main) ([#10127](https://github.com/nextcloud/mail/issues/10127)) ([129b066](https://github.com/nextcloud/mail/commit/129b066e69852e5d6da294d2e705024d9403a5b6))
* **deps:** bump webpack from 5.91.0 to v5.94.0 (main) ([#10062](https://github.com/nextcloud/mail/issues/10062)) ([f66b05a](https://github.com/nextcloud/mail/commit/f66b05ac2f9d0c459c904ad32c3b72fc23ddc16e))
* **dns:** Update public suffix list ([547b906](https://github.com/nextcloud/mail/commit/547b9064c3b65c5a5725a94a618fcd919dc361aa))
* **dns:** Update public suffix list ([2e7ff02](https://github.com/nextcloud/mail/commit/2e7ff02bff6747d9054743d822b8c5e516123b94))
* **dns:** Update public suffix list ([939830c](https://github.com/nextcloud/mail/commit/939830ce13842ce4e568b12400697be31429d82a))
* **dns:** Update public suffix list ([70ecb76](https://github.com/nextcloud/mail/commit/70ecb760ebcc28feac135575cdf6a0afc284dc1c))
* **dns:** Update public suffix list ([9e14c38](https://github.com/nextcloud/mail/commit/9e14c38d45d880e8f1f9cd186660736235799f49))
* Encapsulate PGP/MIME encrypted emails ([3f821e3](https://github.com/nextcloud/mail/commit/3f821e38e37cda3c1ae165a141f1b38f62191fbe))
* **Envelope:** RTL support ([8cd27ad](https://github.com/nextcloud/mail/commit/8cd27ad1ac2e41ef919733ff87a4439f776d7e69))
* fetch attendance status when calendars are loaded ([44b9a36](https://github.com/nextcloud/mail/commit/44b9a36eea9e4e77dee04883b561804b9ca66016)), closes [/github.com/nextcloud/mail/blob/6fc45eb0630b9065f9ccb4c1da5cc9557f7df834/src/App.vue#L49-L50](https://github.com//github.com/nextcloud/mail/blob/6fc45eb0630b9065f9ccb4c1da5cc9557f7df834/src/App.vue/issues/L49-L50)
* fix renaming mailbox hierarchy ([fd6229a](https://github.com/nextcloud/mail/commit/fd6229a8c1291dda099977b2bc98f2ec37e6bd2d))
* Hand PGP/MIME-encrypted emails to Mailvelope ([971f910](https://github.com/nextcloud/mail/commit/971f9104ebb5a8434756149f317a938070af98bc))
* hide show links button when not needed ([9351f0f](https://github.com/nextcloud/mail/commit/9351f0fa31cea520be18762beeacf76ace814a46))
* **iframe:** scroll horizontally in case of overflow ([ee521d4](https://github.com/nextcloud/mail/commit/ee521d46ed0382d27882c302bf208038ffc445fc))
* **imap:** Consider charset for preview text decoding ([625c579](https://github.com/nextcloud/mail/commit/625c579c82a06f2afaa21e130a4fd9f6c99c20ed))
* **imap:** do a single full sync when QRESYNC is enabled ([73ceaf3](https://github.com/nextcloud/mail/commit/73ceaf3037d08f496e864183e0898983a9becf91))
* **imap:** persist vanished messages immediately on EXAMINE commands ([3b577fe](https://github.com/nextcloud/mail/commit/3b577feb4d750fb2811e7488354d0663963c9840))
* increase default SMTP timeout ([e7e62a3](https://github.com/nextcloud/mail/commit/e7e62a38c8bd15bc52b31a04c6b4595df5ec3cc4))
* input icons and native datepicker ([db36047](https://github.com/nextcloud/mail/commit/db360471eee40465868be331c00858dfd280e08e))
* Junk/NotJunk flags ([fb27d1e](https://github.com/nextcloud/mail/commit/fb27d1e9e3d00a0f4463bb08310933740f67e6d6))
* link checking missing scheme ([9bb48cd](https://github.com/nextcloud/mail/commit/9bb48cda5bb74a1552d615ba57e0a4f29b96224b))
* mailbox loading icon position ([16e95a1](https://github.com/nextcloud/mail/commit/16e95a13ee02546c329850370aa3e85b75499bbf))
* **mailto:** Handle BCC recipients only ([970c3ac](https://github.com/nextcloud/mail/commit/970c3ac519c3659174c82ce5c46494b1354f6881))
* make filter routes available for normal users ([95984e8](https://github.com/nextcloud/mail/commit/95984e88d8f5c87a06eaee93fc2ada63128ebf57))
* new message button misalignment ([94ba7d3](https://github.com/nextcloud/mail/commit/94ba7d3015415743c9a13d14b7504f4ca0e55112))
* **notifications:** Notifier::prepare() threw \InvalidArgumentException which is deprecated ([37a2365](https://github.com/nextcloud/mail/commit/37a2365a9e008c2f838d419ffe0cf57ab70628d4))
* open search buttons on focus and fix the wraping ([b469ce3](https://github.com/nextcloud/mail/commit/b469ce35206b82ea71d9d5b57a9cf6dedc5cf32b))
* overlapping text on small screens ([04b8849](https://github.com/nextcloud/mail/commit/04b8849ad9caaf6830c61349098fedcb33f7fa0d))
* phishing detection fixes ([dba8aff](https://github.com/nextcloud/mail/commit/dba8aff42fa07cea8412975c2b834c0482e2a9c2))
* phishing warning layout ([2867a68](https://github.com/nextcloud/mail/commit/2867a68dbde60f379a2705c6756a09697924539f))
* **PhishingDetection:** empty href ([ff608cc](https://github.com/nextcloud/mail/commit/ff608cc973798678e1b94c746958d9f17e22267c))
* **psrlog:** Make the logger compatible with the upcoming bump to psr/log 3 in server ([0a22b3f](https://github.com/nextcloud/mail/commit/0a22b3f174056c7f2b2ebc3eb3e2acfc484cbe73))
* **quick-search:** RTL support ([05e9ec7](https://github.com/nextcloud/mail/commit/05e9ec7af1763d3e4ffe505128ed92292e16184f))
* recipient popover on thread display ([1244a69](https://github.com/nextcloud/mail/commit/1244a691c4c2a49efe833cfef8f54075cd747a4b))
* **release:** Ignore unnecessary files ([0a66bdc](https://github.com/nextcloud/mail/commit/0a66bdcddf9182f0b8f033a6cf95a9dbfb6fa064))
* **release:** Specify release committer ([9f4d57a](https://github.com/nextcloud/mail/commit/9f4d57aea1144bb912fddf4eeffabebe13576412))
* remove depricated multiselect class ([31b11e5](https://github.com/nextcloud/mail/commit/31b11e5afd5c36758e89e7cb163b325cd42e2a53))
* Replace tune icon with filter icon ([71af3f8](https://github.com/nextcloud/mail/commit/71af3f8fb6be790de082eb29c926f6941381da65))
* Revive reply to sender only ([90c9298](https://github.com/nextcloud/mail/commit/90c9298550f0830b70daba05b0f334b14ec00d78))
* **rtl:** phishing warning component ([6516398](https://github.com/nextcloud/mail/commit/6516398e9a2f7d12584cacbe63dea68f4ebc9983))
* **rtl:** Thread title ([62583f8](https://github.com/nextcloud/mail/commit/62583f8fa1bec2a7b072c8c705880bc8d378b7b2))
* **rtl:** userBubble rtl support ([e3b6729](https://github.com/nextcloud/mail/commit/e3b6729ae90b4e879a57dc51ceca76521f3c4f20))
* search modal on small screen ([a3afdd4](https://github.com/nextcloud/mail/commit/a3afdd411c525e41e947ddac86e2146613f5136a))
* select multiple envelopes by holding shift directly ([80f7153](https://github.com/nextcloud/mail/commit/80f71536fdc7ad33c15585bf218c8aa562be5065))
* set content type parameters for attachments ([e3524c8](https://github.com/nextcloud/mail/commit/e3524c810ad82d7a5774bcda9ee4259ab8782a0e))
* thread disappearing after refresh ([fe12a29](https://github.com/nextcloud/mail/commit/fe12a29439c2b3c376819b27d44a034ad8cc2fb6))
* **threading:** Handle threads with duplicate send times ([341b655](https://github.com/nextcloud/mail/commit/341b655467ac672ec2463769ca3df284801f9a87))
* **ui:** Add padding to primary evenlope actions ([63f31a2](https://github.com/nextcloud/mail/commit/63f31a2009e3c0a4aef9e56b9a471ddcaf40ea26))
* **ui:** Remove padding from recipient bubble ([6026b1c](https://github.com/nextcloud/mail/commit/6026b1cc2111858b61077562f8ffe347f13eca8d))
* **ui:** Restore account quota fetching ([6e58a2d](https://github.com/nextcloud/mail/commit/6e58a2d4d13ba1e500cf1048c9295cfe70baae8d))
* **ui:** Restore message/thread styling ([1b94a14](https://github.com/nextcloud/mail/commit/1b94a14ce26608456560bec4955a3dc70852255e))
* use single connection to sync all mailboxes ([57389ba](https://github.com/nextcloud/mail/commit/57389ba85c8842351302a51e963629ed89120d0f))
* wrong path for itinerary executable ([43ed1ca](https://github.com/nextcloud/mail/commit/43ed1ca4f418806a768ef0df1cb9dc9b32170c36))


### Features

* add iMip Request Handling ([e8578ed](https://github.com/nextcloud/mail/commit/e8578edef275e434a2e2318808d0275d25fad378))
* add mention to mail ([f089fad](https://github.com/nextcloud/mail/commit/f089fad6aa59b5927c9f4a96005a22711ae47c8d))
* add recipient info on the right side of the composer ([efb0d60](https://github.com/nextcloud/mail/commit/efb0d605f2387ff426686eeb6339e79a3eeec91e))
* add sieve utils ([9486987](https://github.com/nextcloud/mail/commit/948698742810bc3802340ff94ba55ec28e2583cb))
* ai message summary ([e9286d2](https://github.com/nextcloud/mail/commit/e9286d20d4803cd1d4a3b7635f9c1dcf6fe4dcec))
* classify emails by importance based on subjects ([1907ebc](https://github.com/nextcloud/mail/commit/1907ebc860f49de046640e00b523999a15028e66))
* **deps:** Add Nextcloud 31 support ([bd306d8](https://github.com/nextcloud/mail/commit/bd306d8db5edf661c10b69eaf28ce095634ffab4))
* fiter messages by mention ([fb946a2](https://github.com/nextcloud/mail/commit/fb946a2da61db01a6ab197d523fa95dd7dc6e57b))
* implement periodic full sync job to repair cache inconsistencies ([c0bed86](https://github.com/nextcloud/mail/commit/c0bed86544f5a62fc3924839da669cfe5a6251c1))
* mail filters ([d74c401](https://github.com/nextcloud/mail/commit/d74c401e6653be7d0713cb0c6d2ab358c9cf7516))
* mail provider backend ([ce653d0](https://github.com/nextcloud/mail/commit/ce653d0f49fddc2afe916e5972e0e4642fed4ef6))
* make multiselect menu more discoverable ([085af79](https://github.com/nextcloud/mail/commit/085af794d731d8585098e9c1fc620235a3d161f1))


### Performance Improvements

* don't loop the users without any provisioning configurations ([b76e68f](https://github.com/nextcloud/mail/commit/b76e68f37352f93dd28bc70c2addf1b9f75ee1af))
* skip non-writable calendars ([4296585](https://github.com/nextcloud/mail/commit/42965856b0761038f699ea7e3092498336a7e439))


### Reverts

* Revert "fix: CKEditor translations" ([5a000da](https://github.com/nextcloud/mail/commit/5a000da5fc064bbbf132ad59fd13a2003cba9352))
* Revert "perf: bundle with vite" ([6539d1d](https://github.com/nextcloud/mail/commit/6539d1da520a1531a3febeb27397527db8adb9a1))



# [4.0.0-beta2](https://github.com/nextcloud/mail/compare/v4.0.0-alpha1...v4.0.0-beta2) (2024-08-27)


### Bug Fixes

* **.nextcloudignore:** Exclude php-stemmer tests from package ([aa79c29](https://github.com/nextcloud/mail/commit/aa79c2924e68893d3dbaae9deeb2b6a627d3c0ce)), closes [#9586](https://github.com/nextcloud/mail/issues/9586)
* account deletion modal design ([091960a](https://github.com/nextcloud/mail/commit/091960ae1049393d7b9e538cf657b1068e4c6243))
* **AccountForm:** Fix manual mail server buttons ([4d37cdc](https://github.com/nextcloud/mail/commit/4d37cdc0b746a434af41aa1aa999769c1e7f3bb2))
* add repair job to deleted duplicated cached messages ([22b683c](https://github.com/nextcloud/mail/commit/22b683c0ad1abadef0c7dc267c973caa337b5e03))
* align reply and attachment icon with subject ([8965b73](https://github.com/nextcloud/mail/commit/8965b739d76a27907b78b3632d3b000fc50fa87e))
* **autoconfig:** Refactor DNS query for testing ([56faa48](https://github.com/nextcloud/mail/commit/56faa48b26c68d2a93bee0a8befa715047f60d6e))
* **autoresponder:** enable immediately on an OutOfOfficeStartedEvent ([783263d](https://github.com/nextcloud/mail/commit/783263d2e91016f977db813ac5b5a965c6b88526))
* background-color of outbox-button ([ca8310b](https://github.com/nextcloud/mail/commit/ca8310b6d1479a3009197b87e73bcb24ff10932a))
* background-color of outbox-button ([5131682](https://github.com/nextcloud/mail/commit/51316823d2e6bffcf5f4c2b629d6243c9865d942))
* case insesitive comparison for contact emails ([30d55f7](https://github.com/nextcloud/mail/commit/30d55f79a96519d281badcebd992ce691ad7e16d))
* change appnavigation to appnavigationcaption for the email account ([4ffc09b](https://github.com/nextcloud/mail/commit/4ffc09b450787c882c9ca341798000e39b751215))
* change format button icon ([9700cda](https://github.com/nextcloud/mail/commit/9700cda2fafa6bae5170176c01da260653cf5412))
* Check if mailbox folder is selectable ([be8dcf4](https://github.com/nextcloud/mail/commit/be8dcf48e494c2594ca1a6ce2bdc599b977c3c84))
* close smtp connection after sending or on error ([8f9a89b](https://github.com/nextcloud/mail/commit/8f9a89bfad9c5dedcb129892ca95bafd2594b0f9))
* close the ncselect dropdown when clicked somewhere else ([d6daaef](https://github.com/nextcloud/mail/commit/d6daaef63b474fede424188f60ada7f3dad41be8))
* composer session indicator height ([cd9a9f2](https://github.com/nextcloud/mail/commit/cd9a9f236b05b7b5022cf180b5dd7dee040eb420))
* **composer:** Adjust expand/collapse cc/bcc icon size ([95803ba](https://github.com/nextcloud/mail/commit/95803ba920e60f87520dbf64f1fec60acf3091bb))
* **composer:** Prevent leaving the tab with unsaved changes ([e57db7b](https://github.com/nextcloud/mail/commit/e57db7b01bd7b2bfd793ccb58fd464300cf8fd9d))
* **composer:** Remove to/cc/bcc/subject separators ([a7983c5](https://github.com/nextcloud/mail/commit/a7983c5df04d48da90885e47e874c656169a1baf))
* **composer:** Revive ckeditor translations ([c14cb78](https://github.com/nextcloud/mail/commit/c14cb784cfc7b3aee1de7ea30a4148652af87052))
* create tasks from emails ([facc5bd](https://github.com/nextcloud/mail/commit/facc5bd581ebc344d0bb58f2ba6462b49ed16b15))
* **dashboard:** Fix dashboard icon ([8a2b586](https://github.com/nextcloud/mail/commit/8a2b58615a1a10a123041232e4b9dd2018369bb4))
* **db:** Delete recipients without sub query ([2545318](https://github.com/nextcloud/mail/commit/2545318697ee34c6a8112eeea7b1580af71e0568))
* declare all properties in unit tests ([3955d51](https://github.com/nextcloud/mail/commit/3955d514f5b795c86ab1bb2866ba061f9382bc07))
* Define "isAddAttachmentsOpen" ([ac97a28](https://github.com/nextcloud/mail/commit/ac97a284435299d5025d1d39b5151bb273cce27e))
* **deps:** Apply npm audit fix ([9e53bbb](https://github.com/nextcloud/mail/commit/9e53bbb908da2edcbd39d3ac188794079ae86117))
* **deps:** Apply npm audit fix ([7c2a1c1](https://github.com/nextcloud/mail/commit/7c2a1c1f7e2c9815eabd8ddb46d19d0c81f6e872))
* **deps:** Apply npm audit fix ([7278f5b](https://github.com/nextcloud/mail/commit/7278f5b477df2b848d1d04922f357ca24f88552e))
* **deps:** Apply npm audit fix ([2b0aa94](https://github.com/nextcloud/mail/commit/2b0aa94da03982a33cb0e0e55dccbe7f6d8a7ece))
* **deps:** Apply npm audit fix ([7bb7859](https://github.com/nextcloud/mail/commit/7bb78591fef8ccb345c18b02838b4ceaba9f83af))
* **deps:** bump @ckeditor/ckeditor5-editor-decoupled from 37.0.1 to v37.1.0 (main) ([#9480](https://github.com/nextcloud/mail/issues/9480)) ([1a63205](https://github.com/nextcloud/mail/commit/1a632052ff6c545c43274a6a7b4088b80b8b4614))
* **deps:** bump @nextcloud/auth from 2.2.1 to ^2.3.0 (main) ([#9630](https://github.com/nextcloud/mail/issues/9630)) ([b9cecc4](https://github.com/nextcloud/mail/commit/b9cecc43ce7e0498939342edf183389c55923007))
* **deps:** bump @nextcloud/axios from 2.5.0 to ^2.5.0 (main) ([#9631](https://github.com/nextcloud/mail/issues/9631)) ([8edd1d7](https://github.com/nextcloud/mail/commit/8edd1d7367e267e77fd7af4434dec734140b3b67))
* **deps:** bump @nextcloud/cdav-library from 1.3.0 to ^1.4.0 (main) ([#9777](https://github.com/nextcloud/mail/issues/9777)) ([309a4af](https://github.com/nextcloud/mail/commit/309a4aff5af910a4be790cc07459be29d3d995bf))
* **deps:** bump @nextcloud/cdav-library from 1.4.0 to ^1.5.0 (main) ([#9873](https://github.com/nextcloud/mail/issues/9873)) ([45de8bf](https://github.com/nextcloud/mail/commit/45de8bf43f4e3e54da1669da41875d653eabe897))
* **deps:** bump @nextcloud/cdav-library from 1.5.0 to ^1.5.1 (main) ([#9906](https://github.com/nextcloud/mail/issues/9906)) ([97cd5f4](https://github.com/nextcloud/mail/commit/97cd5f49351036e653537d3b53c69ecb620d7db1))
* **deps:** bump @nextcloud/dialogs from 5.2.0 to ^5.3.0 (main) ([#9572](https://github.com/nextcloud/mail/issues/9572)) ([9da3f56](https://github.com/nextcloud/mail/commit/9da3f5612965f343fcffa60fc592340bad572cde))
* **deps:** bump @nextcloud/dialogs from 5.3.0 to ^5.3.1 (main) ([#9595](https://github.com/nextcloud/mail/issues/9595)) ([e2ce479](https://github.com/nextcloud/mail/commit/e2ce479480d71a2d6abfadcaa14007098c7e5554))
* **deps:** bump @nextcloud/dialogs from 5.3.1 to ^5.3.3 (main) ([#9732](https://github.com/nextcloud/mail/issues/9732)) ([db4be0e](https://github.com/nextcloud/mail/commit/db4be0e1f7e9797a750b3438ac6011009c761bb7))
* **deps:** bump @nextcloud/dialogs from 5.3.3 to ^5.3.4 (main) ([#9774](https://github.com/nextcloud/mail/issues/9774)) ([073aa64](https://github.com/nextcloud/mail/commit/073aa6432905fdfaec8657b8a390e3e05c2c4103))
* **deps:** bump @nextcloud/dialogs from 5.3.4 to ^5.3.5 (main) ([#9821](https://github.com/nextcloud/mail/issues/9821)) ([b4c5e64](https://github.com/nextcloud/mail/commit/b4c5e64cdcb56bc9069ae10e13c43770377bd196))
* **deps:** bump @nextcloud/dialogs from 5.3.5 to ^5.3.6 (main) ([#10027](https://github.com/nextcloud/mail/issues/10027)) ([b46c724](https://github.com/nextcloud/mail/commit/b46c724314a53da60c3454b3579c1fc7e7b89903))
* **deps:** bump @nextcloud/files from 3.1.0 to ^3.1.1 (main) ([#9499](https://github.com/nextcloud/mail/issues/9499)) ([97fbbe9](https://github.com/nextcloud/mail/commit/97fbbe9c40235e618eea9e9068fd9ec2df19c4d6))
* **deps:** bump @nextcloud/files from 3.2.1 to ^3.2.1 (main) ([#9597](https://github.com/nextcloud/mail/issues/9597)) ([44af721](https://github.com/nextcloud/mail/commit/44af72138b06c017d285e25e4781f5e7ed0d5286))
* **deps:** bump @nextcloud/files from 3.2.1 to ^3.4.0 (main) ([#9681](https://github.com/nextcloud/mail/issues/9681)) ([b7c8d7b](https://github.com/nextcloud/mail/commit/b7c8d7bb96491a243e36dcfd5ac2aef0e903acf0))
* **deps:** bump @nextcloud/files from 3.5.1 to ^3.5.1 (main) ([#9775](https://github.com/nextcloud/mail/issues/9775)) ([56d8a98](https://github.com/nextcloud/mail/commit/56d8a987e82632551408bae217622d7bcc8d2296))
* **deps:** bump @nextcloud/files from 3.5.1 to ^3.6.0 (main) ([#9907](https://github.com/nextcloud/mail/issues/9907)) ([7b20678](https://github.com/nextcloud/mail/commit/7b206782fe300d120922b131babf390035bacbbb))
* **deps:** bump @nextcloud/files from 3.6.0 to ^3.8.0 (main) ([#9948](https://github.com/nextcloud/mail/issues/9948)) ([6969d6e](https://github.com/nextcloud/mail/commit/6969d6eca3c3ed081ba1f8657a228f047faff789))
* **deps:** bump @nextcloud/initial-state from 2.1.0 to ^2.2.0 (main) ([#9643](https://github.com/nextcloud/mail/issues/9643)) ([aefeb7f](https://github.com/nextcloud/mail/commit/aefeb7ffb70d52f50d6a01e94ebd6fac19aaedb4))
* **deps:** bump @nextcloud/paths from 2.1.0 to ^2.2.0 (main) ([#9908](https://github.com/nextcloud/mail/issues/9908)) ([f296907](https://github.com/nextcloud/mail/commit/f2969072b4919a8cd37fabfa6e78d95741f97fa3))
* **deps:** bump @nextcloud/paths from 2.2.0 to ^2.2.1 (main) ([#9947](https://github.com/nextcloud/mail/issues/9947)) ([436e983](https://github.com/nextcloud/mail/commit/436e9837b503cb766d10b4d48a4fbefcdf6b459c))
* **deps:** bump @nextcloud/router from 3.0.0 to ^3.0.1 (main) ([#9596](https://github.com/nextcloud/mail/issues/9596)) ([cf9dd13](https://github.com/nextcloud/mail/commit/cf9dd13507befd1e45185e7aae1a0af5e3237655))
* **deps:** bump @nextcloud/vue from 8.11.0 to ^8.11.1 ([e91bea8](https://github.com/nextcloud/mail/commit/e91bea82bc4c77f9b2aa56286d8209c1a87c2ec6))
* **deps:** bump @nextcloud/vue from 8.11.1 to ^8.11.2 ([22a5ae4](https://github.com/nextcloud/mail/commit/22a5ae40b71057c1611a7773f34842d9ce38145c))
* **deps:** bump @nextcloud/vue from 8.11.2 to ^8.13.0 ([facc8ab](https://github.com/nextcloud/mail/commit/facc8ab626acdf7e910a8a287565d13340cfe702))
* **deps:** bump @nextcloud/vue from 8.13.0 to ^8.14.0 ([4ef4e64](https://github.com/nextcloud/mail/commit/4ef4e647d588d3514720fce7ebf946c82f63d6ad))
* **deps:** bump @nextcloud/vue from 8.14.0 to ^8.15.0 ([8e50f95](https://github.com/nextcloud/mail/commit/8e50f95e40a214a8e419ff8162cbb57686021741))
* **deps:** bump @nextcloud/vue from 8.15.0 to ^8.15.1 ([473069e](https://github.com/nextcloud/mail/commit/473069e4f2abcea0fbda41090719aef590a88419))
* **deps:** bump @nextcloud/vue from 8.15.1 to ^8.16.0 ([73b56f1](https://github.com/nextcloud/mail/commit/73b56f12c2f3da8c3000287cc38436b77bb88de5))
* **deps:** bump address-rfc2822 from 2.2.0 to ^2.2.1 (main) ([#9545](https://github.com/nextcloud/mail/issues/9545)) ([80e82ff](https://github.com/nextcloud/mail/commit/80e82ff3c3a6d920244e4d639e164da703d7e178))
* **deps:** bump address-rfc2822 from 2.2.1 to ^2.2.2 (main) ([#9618](https://github.com/nextcloud/mail/issues/9618)) ([5be2d9f](https://github.com/nextcloud/mail/commit/5be2d9fd204280cdd77a56dd471ea633c7539029))
* **deps:** bump bytestream/horde-mime from 2.13.0 to ^2.13.1 (main) ([#9704](https://github.com/nextcloud/mail/issues/9704)) ([4da6baa](https://github.com/nextcloud/mail/commit/4da6baaa2c5fa4acc6c0d55b905cab73b26c6a54))
* **deps:** bump bytestream/horde-mime from 2.13.1 to ^2.13.2 (main) ([#9997](https://github.com/nextcloud/mail/issues/9997)) ([4c7f3f1](https://github.com/nextcloud/mail/commit/4c7f3f11ba672a500d394ead8e4942c20f3d3af8))
* **deps:** bump core-js from 3.36.1 to ^3.37.1 (main) ([#9644](https://github.com/nextcloud/mail/issues/9644)) ([509d675](https://github.com/nextcloud/mail/commit/509d675bb71f7dc3d0cd6b887e1d74563e41301d))
* **deps:** bump dompurify from 3.0.10 to ^3.0.11 ([94b5093](https://github.com/nextcloud/mail/commit/94b50936147d27097154e872bb9debda5a965ac7))
* **deps:** bump dompurify from 3.0.11 to ^3.1.0 (main) ([#9546](https://github.com/nextcloud/mail/issues/9546)) ([1be5cce](https://github.com/nextcloud/mail/commit/1be5ccec727847914944ab1625b2f101c47cf046))
* **deps:** bump dompurify from 3.1.0 to ^3.1.3 (main) ([#9619](https://github.com/nextcloud/mail/issues/9619)) ([1451a01](https://github.com/nextcloud/mail/commit/1451a01cbe8c0e8566a0ebb6307cd36a76ed65e1))
* **deps:** bump dompurify from 3.1.3 to ^3.1.4 (main) ([#9680](https://github.com/nextcloud/mail/issues/9680)) ([981db11](https://github.com/nextcloud/mail/commit/981db11eb87ab737d08db59138405fb40859b4c3))
* **deps:** bump dompurify from 3.1.4 to ^3.1.5 (main) ([#9705](https://github.com/nextcloud/mail/issues/9705)) ([77ce832](https://github.com/nextcloud/mail/commit/77ce83240067203b6d0ab88bc0337c1d91792586))
* **deps:** bump dompurify from 3.1.5 to ^3.1.6 (main) ([#9822](https://github.com/nextcloud/mail/issues/9822)) ([f9a9a1c](https://github.com/nextcloud/mail/commit/f9a9a1c81df96fabd626b2c4a88da1b9fc611d2c))
* **deps:** bump iframe-resizer from 4.3.11 to ^4.4.4 (main) ([#9794](https://github.com/nextcloud/mail/issues/9794)) ([ae39845](https://github.com/nextcloud/mail/commit/ae3984539f28fa2d5ea574182e3c818f2ea49726))
* **deps:** bump iframe-resizer from 4.3.9 to ^4.3.11 (main) ([#9598](https://github.com/nextcloud/mail/issues/9598)) ([4b08392](https://github.com/nextcloud/mail/commit/4b0839274d0f604dd9a9e877bb15184697142862))
* **deps:** bump iframe-resizer from 4.4.4 to ^4.4.5 (main) ([#9872](https://github.com/nextcloud/mail/issues/9872)) ([a537c49](https://github.com/nextcloud/mail/commit/a537c491cbc391d8ae1f66376409f8fcbc6fb4d8))
* **deps:** bump nextcloud/kitinerary-bin from 1.0.2 to ^1.0.3 ([774ac9f](https://github.com/nextcloud/mail/commit/774ac9f5302a51d3526cc3811aa1fffc7448bcef))
* **deps:** bump nextcloud/kitinerary-sys from 1.0.1 to ^1.0.1 (main) ([#9974](https://github.com/nextcloud/mail/issues/9974)) ([c6cc2fa](https://github.com/nextcloud/mail/commit/c6cc2fa5f6ec7193c515181a80658f2e8c65b41a))
* **deps:** bump pinia from 2.1.7 to ^2.2.0 (main) ([#9949](https://github.com/nextcloud/mail/issues/9949)) ([9e67025](https://github.com/nextcloud/mail/commit/9e67025c1a7035ad052259feb6041e8dc4b9c8f1))
* **deps:** bump ramda from 0.29.1 to ^0.30.1 ([120def2](https://github.com/nextcloud/mail/commit/120def2ec0b1a81e169f5bc4e3a28fcfc358a8b7))
* **deps:** bump rubix/ml from 2.4.0 to v2.5.0 (main) ([#9874](https://github.com/nextcloud/mail/issues/9874)) ([2f36913](https://github.com/nextcloud/mail/commit/2f369131b5e1dbcd6856fc3fa6b270f7686fd03f))
* **deps:** bump sabberworm/php-css-parser from 8.5.1 to ^8.6.0 (main) ([#9909](https://github.com/nextcloud/mail/issues/9909)) ([08cc760](https://github.com/nextcloud/mail/commit/08cc760c7a5731704afb5ab422b0125a01bd9688))
* **deps:** bump stylelint from 16.2.1 to ^16.3.1 ([06c5976](https://github.com/nextcloud/mail/commit/06c59764a33c847a6a1d03ed0a203d18e24a4ffd))
* **deps:** bump webdav from 5.4.0 to ^5.5.0 ([8316cc7](https://github.com/nextcloud/mail/commit/8316cc729955e7c254a8ac703f36add04214e6e7))
* **deps:** Replace @nextcloud/vue-dashboard with @nextcloud/vue ([c1cc553](https://github.com/nextcloud/mail/commit/c1cc553ac9e8ce46d8ed643abfcea3e0430782f8))
* don't fail on missing mailbox stats ([1a613e8](https://github.com/nextcloud/mail/commit/1a613e80db91c58e814e212d897acf57dcf9575e))
* duplicate uid repair job failing on postgres ([48a149b](https://github.com/nextcloud/mail/commit/48a149bab4a86d7af86c5b082bec9da57b807c70))
* ellips the subject and position of the important icon ([7dcd2de](https://github.com/nextcloud/mail/commit/7dcd2de0453366462cd096acac33ca262d315146))
* **files:** add static icon for unknown user ([bdb5d30](https://github.com/nextcloud/mail/commit/bdb5d30bf8abf5ebef099459b21929e0da609d24))
* filter change icon to be shown only when the filter changes ([2e0ec87](https://github.com/nextcloud/mail/commit/2e0ec879b44e5be769ad7ba470b673d01fb47547))
* Fine-tune thread summary box design ([b508915](https://github.com/nextcloud/mail/commit/b50891524b9beafea33e199a6beb9b791af5b574))
* handle missing email in contact check ([eb11824](https://github.com/nextcloud/mail/commit/eb11824ea2091a930ef6aae95fc31834c53b62ba))
* honour MDN requests ([752b012](https://github.com/nextcloud/mail/commit/752b0127afecbd85f105761a8c22a909ea68e679))
* inconsistent encoding in saved sent messages ([a93b48e](https://github.com/nextcloud/mail/commit/a93b48eacf23490c9a4140a5028ebd81dfec9061))
* **integration:** Honor sharing to group members restriction ([fb4ae5e](https://github.com/nextcloud/mail/commit/fb4ae5e5d47b7ef5d3a4b2bef66d6b982009b6c9))
* **jobs:** Skip background jobs if no authentication is possible ([f1d3fda](https://github.com/nextcloud/mail/commit/f1d3fda3015c1ace393124a25cf588e37c879981))
* **l10n:** Update mailbox button text from "Edit name" to "Rename" ([1edb630](https://github.com/nextcloud/mail/commit/1edb63067701db0132e2479eb3e5ae1835c42415)), closes [#9108](https://github.com/nextcloud/mail/issues/9108)
* line ending for sieve scripts should be clrf ([1f54a38](https://github.com/nextcloud/mail/commit/1f54a387486d205703d9ec03692f200d3b7f021d)), closes [/www.rfc-editor.org/rfc/rfc5228#section-2](https://github.com//www.rfc-editor.org/rfc/rfc5228/issues/section-2)
* lost focus in reference picker ([13ceb7a](https://github.com/nextcloud/mail/commit/13ceb7a22897d19074f3cf5d8f74c6519c32be84))
* mailbox error empty content alignment ([4b73def](https://github.com/nextcloud/mail/commit/4b73defdc6a0b32812dfd1e52401072ad77975b0))
* make sure inbound_password uses null as default ([443749f](https://github.com/nextcloud/mail/commit/443749f9e6d9fd1122f42ffd5f67ae8e07af2b63))
* migrate advanced search to nc dialog ([558440f](https://github.com/nextcloud/mail/commit/558440f900a1591f637de0f34ba7df355b5a6d93))
* move delete duplicate uids repair step to a job ([c361202](https://github.com/nextcloud/mail/commit/c3612021789b2574feab452d0b64624c369ed1ec))
* **ocs-api:** fix attachment downloadUrl in ocs/v2.php/apps/mail/message/ID ([507ad47](https://github.com/nextcloud/mail/commit/507ad470145d961268e882c4c841e1f0d6889eec))
* **outbox:** add status for messages ([7c59040](https://github.com/nextcloud/mail/commit/7c590407858fa4076e76407eeb545234bd3782ce))
* **outbox:** handle indeterminate smtp errors ([a1daf35](https://github.com/nextcloud/mail/commit/a1daf351f83e27ea1fc4bac2d112966560f04501))
* **outbox:** handle missing raw message gracefully ([66d5e60](https://github.com/nextcloud/mail/commit/66d5e602ac207a908a0931cb66abdc5c64ed2b3d))
* **outbox:** Revive item subname ([25e6f60](https://github.com/nextcloud/mail/commit/25e6f6035b0909a1f267616194716d76dcaa8800))
* PHP deprecations ([d62ac04](https://github.com/nextcloud/mail/commit/d62ac040c4a64501425e068553f54b3331f5d412))
* php lint complaint ([6cda44b](https://github.com/nextcloud/mail/commit/6cda44bbd998b80b55f98210b41dfe4b1f469c02))
* **pi:** load more button needs to be clicked twice ([b57eec0](https://github.com/nextcloud/mail/commit/b57eec0b651a21665b2a399eae5d43599f7d2e91))
* **pi:** section title margins affected by global styles ([30abd01](https://github.com/nextcloud/mail/commit/30abd01dae8c2ab5bf53be814b4c1bde2a4a9303))
* polish list item ([b48317d](https://github.com/nextcloud/mail/commit/b48317d7305298805d6e440b0692bfc0e1c99428))
* **printing:** Fix long emails getting cut for print ([17e5e29](https://github.com/nextcloud/mail/commit/17e5e29f4a2f3336a420d03645fc7af9add2228c))
* **provisioning:** Set master password for passwordless sessions ([43ee642](https://github.com/nextcloud/mail/commit/43ee6428013c32e21d3cb86e7b68c85aa5f298df))
* remove deprecated prototype.substr() method ([2050173](https://github.com/nextcloud/mail/commit/20501734b0ba0e45dd095df61ea7a7a998d56317))
* remove duplicated license info covered by SPDX/reuse ([30b3dcc](https://github.com/nextcloud/mail/commit/30b3dccc1d8a4af84f31b8b0d04c00c4272c42a9))
* Remove instance name from share link add button ([e028f30](https://github.com/nextcloud/mail/commit/e028f30d32a922373bb9392b0fb6a6da2a567978))
* remove the app navigation spacer ([50ed62d](https://github.com/nextcloud/mail/commit/50ed62db6c88c82cbe9adf12d689efc5994cca28))
* remove the global styling from the composer list ([a45841d](https://github.com/nextcloud/mail/commit/a45841dcc046b827a3be7a1b93e19e73c6d7738d))
* remove ununsed package ([01c4faf](https://github.com/nextcloud/mail/commit/01c4fafb933f2538cfda8a688eebb8d57695359b))
* Sanitize forward slashes from name before generating url ([b29bfda](https://github.com/nextcloud/mail/commit/b29bfdadfac3be3bd5a9f8f2bfe2063c3a5f4719))
* save horde cache backend on imap client logout ([cda9d73](https://github.com/nextcloud/mail/commit/cda9d737c4c2754e88108e51057c53123fa51277))
* **search:** Improve quick search element alignment ([919c842](https://github.com/nextcloud/mail/commit/919c842ffa2056979e69e1a63b02f15980482a02))
* **search:** Show placeholder for the mailbox search input ([aa16c44](https://github.com/nextcloud/mail/commit/aa16c44c07c41e541fc5f20771de15dd793d8234))
* send imip when importing an event in mail ([880eca7](https://github.com/nextcloud/mail/commit/880eca7a8fe84706e57350d3f2ff01d804bdc117)), closes [/github.com/nextcloud/3rdparty/blob/ea2fabbd358c9e0f9dae43bcb242b0cf8ee0d178/sabre/vobject/lib/ITip/Broker.php#L245-L254](https://github.com//github.com/nextcloud/3rdparty/blob/ea2fabbd358c9e0f9dae43bcb242b0cf8ee0d178/sabre/vobject/lib/ITip/Broker.php/issues/L245-L254)
* Separate quick search and threads list with a line ([62c32c5](https://github.com/nextcloud/mail/commit/62c32c501508a38923880c83a9fc133c07f06f37))
* set link icon size explicitly ([4b7e433](https://github.com/nextcloud/mail/commit/4b7e4336c03ad5f04994311b02f527e76ad27c85))
* show image colour on dark theme ([3430895](https://github.com/nextcloud/mail/commit/343089506eed4090b936996d5d5effe89a6cbf02))
* Show message reply (all) action in toolbar ([5cd54bc](https://github.com/nextcloud/mail/commit/5cd54bca3ce721117c8047a7c1a04738b06da79a))
* Show text in empty mailbox view ([bc04ae1](https://github.com/nextcloud/mail/commit/bc04ae15a7c3477d74081b4421edce8be34c2312))
* smart reply button jump ([c29f6fe](https://github.com/nextcloud/mail/commit/c29f6fe6a568432308c128b37d6206b0e92949eb))
* **smime:** use whole certificate chain ([c6e28fd](https://github.com/nextcloud/mail/commit/c6e28fd59188ded88c3688a2e3d4988fd09df508)), closes [#9190](https://github.com/nextcloud/mail/issues/9190)
* **tags:** Hide Notjunk tag ([f81843d](https://github.com/nextcloud/mail/commit/f81843d41c759012e0d818463bee596e8b28bb90))
* thread padding ([f019d55](https://github.com/nextcloud/mail/commit/f019d55ca3668e3bc0ce24d312160dc40372458b))
* **threading:** Run manual garbage collection ([060923f](https://github.com/nextcloud/mail/commit/060923f2cb9634914f413e9f56c235b3715d9e83))
* use correct type for button, type for prop ([25b7595](https://github.com/nextcloud/mail/commit/25b759590ae9602392e7da702fa944957e5343c3))
* using shortcut to select drafts shouldnt open the composer ([6cd5628](https://github.com/nextcloud/mail/commit/6cd5628d39d0135ed7cf39df8b72d272e72e3885))


### Features

* add internal addresses ([aab2db9](https://github.com/nextcloud/mail/commit/aab2db92a618babc71fd285e56c11ddd7d2714d6))
* add JSON to occ mail export ([6b725ac](https://github.com/nextcloud/mail/commit/6b725ac3e1f5ecfc1ff05ddaa57d06fa3faa50d0))
* **composer:** Redesign inputs ([ff94dd9](https://github.com/nextcloud/mail/commit/ff94dd9c758f04d3fdb420dcdc6187e1e9977bec))
* **deps:** Drop Nextcloud 26, add 30 support ([7101ad2](https://github.com/nextcloud/mail/commit/7101ad2e4feafc1093d24fc2e3a7f2c16091a361))
* follow up reminders ([221ff11](https://github.com/nextcloud/mail/commit/221ff11205e703eb4757d3a7037959b80432d8b2))
* implement admin setting to disable classification by default ([96c1259](https://github.com/nextcloud/mail/commit/96c12592e888327f939308266db2a7bf6ba7e74a))
* improve the search bar icons ([9eb787c](https://github.com/nextcloud/mail/commit/9eb787c234e716f7bad9c216c1e9362374b99b0a))
* increaze the min and max width for horizontal view ([cef3c44](https://github.com/nextcloud/mail/commit/cef3c44c69f5644ba8cb66bf25a0c75fd1a91fde))
* Log AttachmentMissingError as a warning ([092c924](https://github.com/nextcloud/mail/commit/092c924fb70d0ac79cf823e660f09fdbe56d2388))
* make sieve filter form only resizable vertically ([951774e](https://github.com/nextcloud/mail/commit/951774e20d6f6eef5e106c565fe4fb2c4187a621))
* mark junk mail automatically as read and unimportant ([d9c20c5](https://github.com/nextcloud/mail/commit/d9c20c531b7bf3d13f03710867f3c31fe49450ce))
* **ocs:** add OCS extractor and workflow ([e854dc7](https://github.com/nextcloud/mail/commit/e854dc7efc7f97b98c9e1e12be949de0acdc7b04))
* **ocs:** document get api and amend return types ([929873d](https://github.com/nextcloud/mail/commit/929873db6bf6edd711030002606c63828c3ec7c6))
* **ocs:** notify of new messages and provide API endpoint to retrieve its contents ([71dbc51](https://github.com/nextcloud/mail/commit/71dbc51dca58d51f419e09cc4bff7bed49adbbd4))
* **ocs:** send a message via api ([253d0c8](https://github.com/nextcloud/mail/commit/253d0c81f4859b8e65d3940638d2e33ffed0ea27))
* search on subject, to, from by default ([f93ca3c](https://github.com/nextcloud/mail/commit/f93ca3c665c9dd486044141534dd538062b75b37))
* separate attachment from three-dot-menu ([3e6529c](https://github.com/nextcloud/mail/commit/3e6529c70b0ec7511ba6c6960266a36bffd9133a))
* **utility:** make json methods work the same for ([bfa0d7b](https://github.com/nextcloud/mail/commit/bfa0d7b3013212e21782e27518c8d7c79749a24c))


### Performance Improvements

* Use local caches for avatars ([bd75d0a](https://github.com/nextcloud/mail/commit/bd75d0abc4a397b3618ff74af0a49742079ed85b))


### Reverts

* Revert "Fix: generate event data fails for threads across multiple mailboxes" ([09ded27](https://github.com/nextcloud/mail/commit/09ded27c2215a2516693702962c29a1b2cc2ae10))



# [3.6.0-beta3](https://github.com/nextcloud/mail/compare/v3.6.0-beta2...v3.6.0-beta3) (2024-03-20)


### Bug Fixes

* **deps:** Apply npm audit fix ([c5e76e6](https://github.com/nextcloud/mail/commit/c5e76e68d0f7efdbac2b922174e81507039ea67c))
* **deps:** bump @nextcloud/cdav-library from 1.1.0 to ^1.3.0 (main) ([#9437](https://github.com/nextcloud/mail/issues/9437)) ([f26f421](https://github.com/nextcloud/mail/commit/f26f4218052238410e3e8441fe00133e12cf4cc3))
* **deps:** bump @nextcloud/dialogs from 5.1.2 to ^5.2.0 (main) ([#9481](https://github.com/nextcloud/mail/issues/9481)) ([78308d9](https://github.com/nextcloud/mail/commit/78308d92ea25cad30dbd3fa134b8fd3127c62d18))
* **deps:** bump @nextcloud/vue from 8.10.0 to ^8.11.0 ([481e00c](https://github.com/nextcloud/mail/commit/481e00cd8d2abf8e31b6219e5cc077baceb8d79a))
* **deps:** bump bytestream/horde-imap-client from 2.33.1 to ^2.33.2 (main) ([#9460](https://github.com/nextcloud/mail/issues/9460)) ([6f4e2c5](https://github.com/nextcloud/mail/commit/6f4e2c52f3e070c09dd01fcbb3369731e42be54b))
* **deps:** bump core-js from 3.36.0 to ^3.36.1 (main) ([#9475](https://github.com/nextcloud/mail/issues/9475)) ([6d1442d](https://github.com/nextcloud/mail/commit/6d1442d2e4b383000f27f48152c8009cd5bf88ee))
* **deps:** bump dompurify from 3.0.9 to ^3.0.10 (main) ([#9476](https://github.com/nextcloud/mail/issues/9476)) ([aca2138](https://github.com/nextcloud/mail/commit/aca21388ebc5eb630a7ecb6e40306e6ddd546889))
* display iCloud messages ([8417e52](https://github.com/nextcloud/mail/commit/8417e52e517bdad8003c9d63a2a66f0268bb4c9b))



# [3.6.0-beta2](https://github.com/nextcloud/mail/compare/v3.6.0-beta1...v3.6.0-beta2) (2024-03-12)


### Bug Fixes

* add command to repair broken autoresponders ([60b199e](https://github.com/nextcloud/mail/commit/60b199ebcbd818652bafcfea0958d7b32b4ea5c6))
* add name_hash as nullable ([d8de6d2](https://github.com/nextcloud/mail/commit/d8de6d2e30332a3a51d37225de680574c137f0ab))
* Alien envelopes ([8dfae53](https://github.com/nextcloud/mail/commit/8dfae5396194f6b6613f9e6dafc946e682f03fe0))
* allow syncing of mailboxes with a trailing space ([9783069](https://github.com/nextcloud/mail/commit/9783069f6b8bb36f57d0b3e65a8384cebadf93f2))
* **autoresponder:** use subject placeholder instead of ooo short message ([5899ebe](https://github.com/nextcloud/mail/commit/5899ebe00a2911421160396c49a7e74c0d5fa780))
* cache accounts by userId in AccountService ([c69c7d7](https://github.com/nextcloud/mail/commit/c69c7d724feb7ac943ff61c7ab57f93e2f1dde96))
* **clean-up:** remove all outdated classifier not only 100 per day ([0e3fcce](https://github.com/nextcloud/mail/commit/0e3fccec8f9555cd8d1b2bf72092120d73005ba3))
* **composer:** creating new options in recipient selects ([ffd78d5](https://github.com/nextcloud/mail/commit/ffd78d51c3bb46035ee705cb8a52de1699da98ba))
* **composer:** duplicate label in to, cc and bcc selects ([5fec0d1](https://github.com/nextcloud/mail/commit/5fec0d1f19467dd2826e24c43e66cb114911a30b))
* **db:** add version check for index with length ([2cafaa1](https://github.com/nextcloud/mail/commit/2cafaa1ae08185d46c81feef451a447a26c821ad))
* **db:** Avoid dirty read for collected addresses ([66fdc0b](https://github.com/nextcloud/mail/commit/66fdc0bbe0b6497320eef449cc5ed644e91025fd))
* **db:** Avoid dirty read for local message updates ([fff840a](https://github.com/nextcloud/mail/commit/fff840ac4f88c12cd484af0cd730a913e92e6865))
* **db:** Avoid dirty reads while deleting messages by uid ([e92114e](https://github.com/nextcloud/mail/commit/e92114e90e7733d1a7eccfa94067fb5699df7075))
* **deps:** Apply npm audit fix ([e97f337](https://github.com/nextcloud/mail/commit/e97f337049be90e03f28dddec57bcf5af0555410))
* **deps:** bump @nextcloud/calendar-js from 6.0.1 to ^6.1.0 (main) ([#9068](https://github.com/nextcloud/mail/issues/9068)) ([00bf78b](https://github.com/nextcloud/mail/commit/00bf78bfed62af45678eeb6a08c130378a6d48f2))
* **deps:** bump @nextcloud/dialogs from 4.1.0 to ^4.2.5 (main) ([#8797](https://github.com/nextcloud/mail/issues/8797)) ([cadad6e](https://github.com/nextcloud/mail/commit/cadad6e2245c6c5a6f47308a1cdf22eda6c3d4e7))
* **deps:** bump @nextcloud/dialogs from 4.2.5 to ^4.2.6 (main) ([#9377](https://github.com/nextcloud/mail/issues/9377)) ([210d79c](https://github.com/nextcloud/mail/commit/210d79cc9d88e185298409b00c48fb0681f2d297))
* **deps:** bump @nextcloud/dialogs from 4.2.6 to v5 ([4679883](https://github.com/nextcloud/mail/commit/4679883e2eabc871bd4fcd171a18a47262635b9a))
* **deps:** bump @nextcloud/files from 2.1.0 to v3 ([2de7e60](https://github.com/nextcloud/mail/commit/2de7e60c13ca3eda51aa7159779e706b22690e6a))
* **deps:** bump @nextcloud/moment from 1.2.2 to ^1.3.1 (main) ([#9396](https://github.com/nextcloud/mail/issues/9396)) ([1932e0f](https://github.com/nextcloud/mail/commit/1932e0f427993f2554597f4050fcdf18a3a77beb))
* **deps:** bump @nextcloud/router from 2.2.0 to ^2.2.1 (main) ([#9360](https://github.com/nextcloud/mail/issues/9360)) ([9dd2149](https://github.com/nextcloud/mail/commit/9dd2149922af23b4b3fc8506e7a695fc37d252bd))
* **deps:** bump @nextcloud/router from 2.2.1 to v3 ([b11cd98](https://github.com/nextcloud/mail/commit/b11cd9849916668db903cad34b0180cbe70fee44))
* **deps:** bump @nextcloud/vue from 7.12.6 to ^7.12.7 ([6af3637](https://github.com/nextcloud/mail/commit/6af36374027ad41a7f1fd9b5f8737c035315b019))
* **deps:** bump @nextcloud/vue from 8.5.0 to ^8.6.2 ([f68dd5a](https://github.com/nextcloud/mail/commit/f68dd5aead98d77dcf7914fa8dc2ba6e03406301))
* **deps:** bump @nextcloud/vue from 8.6.2 to ^8.10.0 ([33a3e38](https://github.com/nextcloud/mail/commit/33a3e383a6494c16674f6907d4cfcbe8e22a99dd))
* **deps:** bump address-rfc2822 from 2.1.0 to ^2.2.0 (main) ([#9405](https://github.com/nextcloud/mail/issues/9405)) ([584ed59](https://github.com/nextcloud/mail/commit/584ed59235b1c248decbca3238343498ed37a152))
* **deps:** bump core-js from 3.33.2 to ^3.33.3 (main) ([#9083](https://github.com/nextcloud/mail/issues/9083)) ([1393394](https://github.com/nextcloud/mail/commit/13933946ba76d1e6ec8d53b191bc7f88e401a98f))
* **deps:** bump core-js from 3.33.3 to ^3.34.0 (main) ([#9166](https://github.com/nextcloud/mail/issues/9166)) ([4ee62af](https://github.com/nextcloud/mail/commit/4ee62afe03553201a5ecef5036974b96af92e8c2))
* **deps:** bump core-js from 3.34.0 to ^3.36.0 (main) ([#9406](https://github.com/nextcloud/mail/issues/9406)) ([4afd9d8](https://github.com/nextcloud/mail/commit/4afd9d85fda87194dd7b26e2c93dfe76623d58e2))
* **deps:** bump dompurify from 3.0.6 to ^3.0.9 (main) ([#9270](https://github.com/nextcloud/mail/issues/9270)) ([f72b9f4](https://github.com/nextcloud/mail/commit/f72b9f427179e032096481df7e0a9c6a29ac6c03))
* **deps:** bump ezyang/htmlpurifier from 4.16.0 to v4.17.0 (main) ([#9085](https://github.com/nextcloud/mail/issues/9085)) ([a1e4110](https://github.com/nextcloud/mail/commit/a1e41106258eadeb1d98d5bb58e815c04f49aa00))
* **deps:** bump iframe-resizer from 4.3.7 to ^4.3.9 (main) ([#9084](https://github.com/nextcloud/mail/issues/9084)) ([68c9672](https://github.com/nextcloud/mail/commit/68c96723f491461c3e06325d43a3cf908c5d2d1f))
* **deps:** bump js-base64 from 3.7.5 to ^3.7.6 (main) ([#9361](https://github.com/nextcloud/mail/issues/9361)) ([6eadbce](https://github.com/nextcloud/mail/commit/6eadbcefd7dcd8f230f23fb26a6c26e03c41ad50))
* **deps:** bump js-base64 from 3.7.6 to ^3.7.7 (main) ([#9378](https://github.com/nextcloud/mail/issues/9378)) ([cbe62e4](https://github.com/nextcloud/mail/commit/cbe62e4890887650fde156d254d6891f482d24c5))
* **deps:** bump nextcloud/kitinerary-bin from 1.0.0 to ^1.0.2 (main) ([#9379](https://github.com/nextcloud/mail/issues/9379)) ([2132361](https://github.com/nextcloud/mail/commit/2132361862dc2c4774993544afcfcfbe3820228e))
* **deps:** bump p-limit from 4.0.0 to v5 ([2b99aba](https://github.com/nextcloud/mail/commit/2b99aba140a505c63f787298e0a410a45b7beda4))
* **deps:** bump sabberworm/php-css-parser from 8.4.0 to ^8.5.1 (main) ([#9409](https://github.com/nextcloud/mail/issues/9409)) ([0a52127](https://github.com/nextcloud/mail/commit/0a521273f4916b02479b44284ff06f95535484f1))
* **deps:** bump stylelint from 15.11.0 to v16 ([5238442](https://github.com/nextcloud/mail/commit/5238442d0cd3f34c6e11e2ece208b2519b25a47d))
* **deps:** bump vue monorepo from 2.7.15 to ^2.7.16 (main) ([#9380](https://github.com/nextcloud/mail/issues/9380)) ([f2015c4](https://github.com/nextcloud/mail/commit/f2015c4a9f433d470b9b33b52145ef81581bb3b5))
* **deps:** bump vue-material-design-icons from 5.2.0 to ^5.3.0 (main) ([#9407](https://github.com/nextcloud/mail/issues/9407)) ([3c2db50](https://github.com/nextcloud/mail/commit/3c2db50eb68f3e629f67ea4f6d9d9fb50dcf13ca))
* **deps:** bump webdav from 4.11.3 to v5 ([184fba5](https://github.com/nextcloud/mail/commit/184fba5ad2a1960aac7905b905c17ab7c0878559))
* **deps:** Switch KItinerary vendor ([736731f](https://github.com/nextcloud/mail/commit/736731f1b0169178a8e2fc79a2c8fa073cc42e8c))
* **encoding:** better character encoding ([176e074](https://github.com/nextcloud/mail/commit/176e074df28a0a6d0c335ff141648743d3cb96c7))
* Hack CSS to restore envelope styling ([d8c9f4e](https://github.com/nextcloud/mail/commit/d8c9f4edf898d11fb81e59273697a7cc3e663da6))
* **imap:** Only rate limit actual auth errors ([b19918d](https://github.com/nextcloud/mail/commit/b19918dbd5d1f63aef32d6c738bc9a45117e2832))
* **imap:** Pass flags as array for the STORE command ([4d1879d](https://github.com/nextcloud/mail/commit/4d1879d3e25777c69108ba8093d6c2888173e0da))
* improve autoresponder time zone handling ([f0847be](https://github.com/nextcloud/mail/commit/f0847be20afb86850f57d40cd03ab0f052219846))
* **integration:** Allow LLM event titles/agendas for non-admins ([2823ea2](https://github.com/nextcloud/mail/commit/2823ea27bf876b3e66750133f3ba8681fc2d00a6))
* listen to more out-of-office events to prevent missed changes ([ee63978](https://github.com/nextcloud/mail/commit/ee639783bab0576eb12814f0c69d418ff83ea49e))
* **message:** Translate task description label ([8887dbb](https://github.com/nextcloud/mail/commit/8887dbb3d1ddf5a320c4416daad2527d14d546d3))
* **navigation:** Only make mailboxes with children collapsible ([ae43682](https://github.com/nextcloud/mail/commit/ae436822833038ec497db04836f6a63ce34310a0))
* only load thread summary for threads with at least 3 messages. ([88ad956](https://github.com/nextcloud/mail/commit/88ad956d2e8dd059bde23daea9d076c695890b08))
* **provisioning:** Clean up orphaned accounts ([ed228bb](https://github.com/nextcloud/mail/commit/ed228bb807db59a17b2250c92a20af7083c028fb))
* **provisioning:** Do not require master password if disabled ([410e9bb](https://github.com/nextcloud/mail/commit/410e9bba356aa9d3508169be256ffe5d4f6c7244))
* **quota:** don't divide by limit zero ([dd788e7](https://github.com/nextcloud/mail/commit/dd788e74df60acc4ca92afb0573a1de1e7d3797a))
* **search:** Align advanced search UI elements better ([7b42142](https://github.com/nextcloud/mail/commit/7b4214215cd10b3ffea5a1eddfb2ba6435dd2646))
* **search:** Reduce advanced search icon size ([6042454](https://github.com/nextcloud/mail/commit/60424542fbd8d2cf466506fbaaf28de0f6964d27))
* **setup:** Fix rate limit annotation syntax ([#9216](https://github.com/nextcloud/mail/issues/9216)) ([a3f1970](https://github.com/nextcloud/mail/commit/a3f197033a8f3ed3636177a4af9310564157d3c2)), closes [nextcloud/mail#9170](https://github.com/nextcloud/mail/issues/9170) [/github.com/nextcloud/server/blob/7502c19ddd43853c3b4fad1e2df91aed19e6b626/lib/private/AppFramework/Utility/ControllerMethodReflector.php#L66](https://github.com//github.com/nextcloud/server/blob/7502c19ddd43853c3b4fad1e2df91aed19e6b626/lib/private/AppFramework/Utility/ControllerMethodReflector.php/issues/L66)
* **setup:** Increase rate limit ([89876e1](https://github.com/nextcloud/mail/commit/89876e13b3e94082582c8fd466261c5c12319e43))
* **setup:** Sort MX records by weight ([684a215](https://github.com/nextcloud/mail/commit/684a215e8119d4f30b826c1da63a1f83972fb3cd))
* **setup:** Use MX record TLD for ISPDB lookup ([1b2f3a0](https://github.com/nextcloud/mail/commit/1b2f3a012fb8be2ac2ec6dc5fb4294bff9a4e618))
* **setup:** Use MX sort result ([da9b578](https://github.com/nextcloud/mail/commit/da9b57815fe223468fbe60630346c38da920f934))
* **smime:** alias to cert mapping in account settings ([ed7c152](https://github.com/nextcloud/mail/commit/ed7c15297f00c24e122d87c0eea029d23d670bbc))
* **sync:** force full sync when the server reports QRESYNC ([eacd84c](https://github.com/nextcloud/mail/commit/eacd84c7b279e3b0659611f8e0fe9628ed3a207a))
* Use property_exists for SimpleXMLElement checks ([3e8aeec](https://github.com/nextcloud/mail/commit/3e8aeec36a141961f31ae69d46a9e3cb123ce024))


### Features

* apply personal out-of-office data to the auto responder ([3cbdf1f](https://github.com/nextcloud/mail/commit/3cbdf1f302aa136db72feda1e32bbdb76f3622ee))
* **composer:** Use editor toolbar instead of balloon ([e9f068f](https://github.com/nextcloud/mail/commit/e9f068fd0c225f48cbc031b929743edb4155e31a))
* **deps:** Support Nextcloud 29 ([5b43ae2](https://github.com/nextcloud/mail/commit/5b43ae2a19ff88f463369e8e232d76cefd9fb86c))
* **integration:** Combine all LLM feature flags ([8c934bd](https://github.com/nextcloud/mail/commit/8c934bd74785abc8b43fb2e5f33fcb8ba3f8ae86))
* **integration:** Support DESCRPTION for events ([f80bef4](https://github.com/nextcloud/mail/commit/f80bef4dbb0426903dabe019b75f6ef6801b115b))
* **integration:** Use LLM to fill event details ([eab26c4](https://github.com/nextcloud/mail/commit/eab26c477374cb2179f433e36d4ff0ace0ba9582))
* move threads not messages in drag-and-drop ([c18a1e4](https://github.com/nextcloud/mail/commit/c18a1e46b389130d53140380c46f85b4216c9a76))
* **smime:** allow selection of untrusted certs ([6111216](https://github.com/nextcloud/mail/commit/611121620e0d489216d2aa2de569ba54a397079a))


### Performance Improvements

* Add performance logger to clean up ([48550d6](https://github.com/nextcloud/mail/commit/48550d64dae9d7483fec21941cb4df7f4ae12e65))
* **db:** Add message_id index for mail_messages table ([7e32031](https://github.com/nextcloud/mail/commit/7e32031d563a0437fbbe382807e9e8b1ca74f2e2))
* **db:** optimise indices of mail tables ([4c356d6](https://github.com/nextcloud/mail/commit/4c356d6995d1ce6a38763f855e309dfb02e37eeb))
* **sync:** Reduce db operations for accounts without CONDSTORE ([413dfbb](https://github.com/nextcloud/mail/commit/413dfbb6b0e772ebe0b44f75f6a6057582165b8f))



# [3.5.0-beta3](https://github.com/nextcloud/mail/compare/v3.5.0-beta2...v3.5.0-beta3) (2023-11-14)


### Features

* **advanced-search:** allow date and recipient search ([8e12c63](https://github.com/nextcloud/mail/commit/8e12c633ddd3c20c70099c9ab94705d9eb44f7f0))



# [3.5.0-beta2](https://github.com/nextcloud/mail/compare/v3.5.0-beta1...v3.5.0-beta2) (2023-11-09)


### Bug Fixes

* **accessibility:** Add arial-label to NcActionButtons without text ([7c440e1](https://github.com/nextcloud/mail/commit/7c440e130e6cb3ff4ca3cd76f01d0262a18c1d03))
* add expiration for itinerary cache ([4c60847](https://github.com/nextcloud/mail/commit/4c608472c08c465713b9e14f32877dd23ce0e4e2))
* Add missing background box for redirect page ([953998e](https://github.com/nextcloud/mail/commit/953998e0af98453f5f2cf3edfe7f10bc489c431c))
* add preview enhancement job to new accounts joblist ([09ba345](https://github.com/nextcloud/mail/commit/09ba345edf21d6a13ca994b672af215dd37e3052))
* Allow dynamic autoloading for classes added during upgrade ([d81bcca](https://github.com/nextcloud/mail/commit/d81bcca8c147019b506f6011ce9c8863f18814b3))
* allow sending of messages with empty body content ([646ccfe](https://github.com/nextcloud/mail/commit/646ccfe38e54877d06de934ee61774a4688d1dfb))
* archiving messages via shortcut ([0569444](https://github.com/nextcloud/mail/commit/0569444b2908b17198ba4419679ee0322dd639ac))
* **attachments:** fetch message once when saving attachments in files ([f7921f1](https://github.com/nextcloud/mail/commit/f7921f19106b0e0584fccb5260b0c0a544706b4d))
* **autocomplete:** make system address book searchable not just full matches ([d8be257](https://github.com/nextcloud/mail/commit/d8be2578ca29e272e334c7ec69467c9c5ea25edf))
* **avatar:** Validate favicon hosts ([4d63219](https://github.com/nextcloud/mail/commit/4d6321962973c947b21181cc9ffb7e272d9cb926))
* **bgJob:** Fix DB-Query for open drafts ([4530a34](https://github.com/nextcloud/mail/commit/4530a34ec5e69a4d94e3af62636f430760f29234))
* button style ([6bb69c7](https://github.com/nextcloud/mail/commit/6bb69c7f0c5e61b40a31ce5a3bb1e3a3d8ef0932))
* Check strict cookies for image proxy ([be36e3e](https://github.com/nextcloud/mail/commit/be36e3e342c0d889670ac80434f07c5cabba6159))
* **classification:** Delete historic data ([8e1e5ea](https://github.com/nextcloud/mail/commit/8e1e5ea65f6db951a95cdec50f50d3f29880a554))
* **classification:** refactor persistence ([a23dac9](https://github.com/nextcloud/mail/commit/a23dac94a52d98cd7c64d62944b7d217bb8a0170))
* **cleanup:** clean up mail_message_tags and mail_tags ([68e0b9b](https://github.com/nextcloud/mail/commit/68e0b9b0c1efd1efe9b73daabd3d81a9ccf6dfc4))
* **composer:** add gap between primary actions ([4a90cd8](https://github.com/nextcloud/mail/commit/4a90cd809c0e2e7f6e9ff652f1f885e3568cbb41))
* **composer:** forward messages as attachments ([81fbc14](https://github.com/nextcloud/mail/commit/81fbc143aea28dbdf220c9e57390b4de11583eba))
* Convert drafts to outbox messages before sending ([b74afd3](https://github.com/nextcloud/mail/commit/b74afd3fee114ff9b0e1460c12e95a20d2c71a09))
* dashboard loading forever ([bac8f1a](https://github.com/nextcloud/mail/commit/bac8f1ae8ba32f2c3b69cc96258f907e9839f0d9)), closes [/github.com/browserify/node-util/issues/57#issuecomment-764436352](https://github.com//github.com/browserify/node-util/issues/57/issues/issuecomment-764436352)
* **db:** Identify retention and snooze mailboxes uniquely ([af20473](https://github.com/nextcloud/mail/commit/af20473aa7ddd6c80235d33535ad9a8eb14b2fa3))
* **db:** Run read-write-update of mailboxes in transaction ([f6154c5](https://github.com/nextcloud/mail/commit/f6154c528aadc43021987de967401682c9797563))
* deprecation warning for drafts controller test ([07c15f2](https://github.com/nextcloud/mail/commit/07c15f2b26cb5f97654f57d80df767d735faac91))
* **deps:** bump @ckeditor/ckeditor5-dev-utils from 33.0.1 to v34 ([96d13ae](https://github.com/nextcloud/mail/commit/96d13ae7941c667f1a37e3f7eb7cf47f0c369116))
* **deps:** bump @ckeditor/ckeditor5-dev-utils from 34.0.2 to ~34.1.2 ([86242da](https://github.com/nextcloud/mail/commit/86242da8c90991f32dc8e6a9d7bd19b51519a632))
* **deps:** bump @ckeditor/ckeditor5-dev-utils from 34.1.2 to ~34.1.3 ([85fa23a](https://github.com/nextcloud/mail/commit/85fa23a4c9ab6e672db1071e87067c94af2fb145))
* **deps:** bump @ckeditor/ckeditor5-dev-utils from 34.1.3 to v35 ([092a0dd](https://github.com/nextcloud/mail/commit/092a0dd1d77c8739cbfa175cbf4112db572284e5))
* **deps:** bump @ckeditor/ckeditor5-dev-utils from 35.0.3 to ~35.0.6 ([99f336f](https://github.com/nextcloud/mail/commit/99f336f1015def3a7c24e6d8d81d5f2f0bf6b721))
* **deps:** bump @ckeditor/ckeditor5-dev-utils from 35.0.6 to v37 ([d7822c1](https://github.com/nextcloud/mail/commit/d7822c12b2eec3c88764b98042332da3a4be449f))
* **deps:** bump @nextcloud/auth from 2.0.0 to ^2.1.0 ([d8855ce](https://github.com/nextcloud/mail/commit/d8855ce558315176129d9e2f6875921853a6eaff))
* **deps:** bump @nextcloud/auth from 2.1.0 to ^2.2.1 (main) ([#8887](https://github.com/nextcloud/mail/issues/8887)) ([a3d2a77](https://github.com/nextcloud/mail/commit/a3d2a77d44b047fd304e76ad7f1833f39d5e31d8))
* **deps:** bump @nextcloud/axios from 2.3.0 to ^2.4.0 ([eb29ab7](https://github.com/nextcloud/mail/commit/eb29ab77b38ef8b51c36cd6a94c6d587ac7d62ac))
* **deps:** bump @nextcloud/calendar-js from 3.2.0 to v5 ([bcee50a](https://github.com/nextcloud/mail/commit/bcee50a852bae25850ec802d5378fd978d28b7df))
* **deps:** bump @nextcloud/calendar-js from 5.0.3 to ^5.0.4 ([67d6099](https://github.com/nextcloud/mail/commit/67d6099971d5ba7fe619d95a36cb0e48ec8033f3))
* **deps:** bump @nextcloud/calendar-js from 5.0.4 to ^5.0.5 ([a3df9dc](https://github.com/nextcloud/mail/commit/a3df9dcd7f17f53699a615b8f17fb85ebe4072a8))
* **deps:** bump @nextcloud/calendar-js from 5.0.5 to v6 ([1bfce7e](https://github.com/nextcloud/mail/commit/1bfce7e8f794607e47b962ef83d499a40f52981d))
* **deps:** bump @nextcloud/calendar-js from 6.0.0 to ^6.0.1 ([9da3cb1](https://github.com/nextcloud/mail/commit/9da3cb105b419c8155888f1681935ae4cfe9427d))
* **deps:** bump @nextcloud/dialogs from 3.2.0 to v4 ([1086158](https://github.com/nextcloud/mail/commit/10861585a80b9d42955e196c167928a92ce6204b))
* **deps:** bump @nextcloud/dialogs from 4.0.1 to ^4.1.0 (main) ([#8662](https://github.com/nextcloud/mail/issues/8662)) ([8e05e5c](https://github.com/nextcloud/mail/commit/8e05e5c1bc6f7e5b7c41bf315484918281eedd8d))
* **deps:** bump @nextcloud/initial-state from 2.0.0 to ^2.1.0 (main) ([#8691](https://github.com/nextcloud/mail/issues/8691)) ([46f47ec](https://github.com/nextcloud/mail/commit/46f47ec7f94864caabcb27a69b2f851f84d2d105))
* **deps:** bump @nextcloud/l10n from 2.1.0 to ^2.2.0 (main) ([#8833](https://github.com/nextcloud/mail/issues/8833)) ([34a1ca0](https://github.com/nextcloud/mail/commit/34a1ca02a0ac7989b108fdb02311d2222bb92a6b))
* **deps:** bump @nextcloud/logger from 2.5.0 to ^2.7.0 (main) ([#8888](https://github.com/nextcloud/mail/issues/8888)) ([74b0576](https://github.com/nextcloud/mail/commit/74b05768d7f0caf5dac155552cffccbe51a56185))
* **deps:** bump @nextcloud/moment from 1.2.1 to ^1.2.2 (main) ([#8970](https://github.com/nextcloud/mail/issues/8970)) ([027069e](https://github.com/nextcloud/mail/commit/027069eb7ab742ae5fff34a8da9688b1bd69566d))
* **deps:** bump @nextcloud/router from 2.0.1 to ^2.1.1 ([83267ef](https://github.com/nextcloud/mail/commit/83267ef03d146e32bab35beb36424ddb1fdc82cd))
* **deps:** bump @nextcloud/router from 2.1.1 to ^2.1.2 ([4bcf00b](https://github.com/nextcloud/mail/commit/4bcf00bb21d3ad519245f17e114ffe946137143f))
* **deps:** bump @nextcloud/router from 2.1.2 to ^2.2.0 (main) ([#8999](https://github.com/nextcloud/mail/issues/8999)) ([0b9ccea](https://github.com/nextcloud/mail/commit/0b9ccea3abf7807faef10828ecbe03232900ff3e))
* **deps:** bump @nextcloud/vue from 7.11.3 to ^7.11.4 ([756b508](https://github.com/nextcloud/mail/commit/756b50801c04fe4627175a8469824775003f833f))
* **deps:** bump @nextcloud/vue from 7.11.4 to ^7.12.0 ([4f4c2e6](https://github.com/nextcloud/mail/commit/4f4c2e63835c8779fbd2baffcf834de5634388ae))
* **deps:** bump @nextcloud/vue from 7.12.0 to ^7.12.1 ([d4ee8a1](https://github.com/nextcloud/mail/commit/d4ee8a129a68a512d4f2762b4e709439e8e968a2))
* **deps:** bump @nextcloud/vue from 7.12.1 to ^7.12.2 ([2d6c7be](https://github.com/nextcloud/mail/commit/2d6c7be52b3214d151df19562fd9b7f44be35ac1))
* **deps:** bump @nextcloud/vue from 7.12.2 to ^7.12.4 ([ef1f9b5](https://github.com/nextcloud/mail/commit/ef1f9b51407c5108bb5a5bb796ebd319896268eb))
* **deps:** bump @nextcloud/vue from 7.12.4 to ^7.12.6 ([93d92ae](https://github.com/nextcloud/mail/commit/93d92ae227566595167cd989c65f2a899aa157cf))
* **deps:** bump @nextcloud/vue from 7.5.0 to ~7.8.0 ([93d1016](https://github.com/nextcloud/mail/commit/93d1016a48435a6fbcc9165da126dbe9556a8907))
* **deps:** bump @nextcloud/vue from 7.7.0 to ^7.7.1 ([6d012a3](https://github.com/nextcloud/mail/commit/6d012a3d0b316bd74e1f476280fbd68fb33bdf07))
* **deps:** bump @nextcloud/vue from 7.8.0 to ^7.8.5 ([59d1982](https://github.com/nextcloud/mail/commit/59d1982e7b74f417a69c03643e15986be77d3d9c))
* **deps:** bump @nextcloud/vue from 7.8.5 to ^7.11.3 ([ec4732b](https://github.com/nextcloud/mail/commit/ec4732bce76f6b1ea97e9f952f027459cf57acb0))
* **deps:** bump @nextcloud/vue-dashboard from 2.0.1 to ^2.0.1 ([f636457](https://github.com/nextcloud/mail/commit/f63645707ac4d6e5478039ffc7f31e50f7717d55))
* **deps:** bump arthurhoaro/favicon from 1.3.3 to ^1.3.4 (main) ([#8995](https://github.com/nextcloud/mail/issues/8995)) ([04fa7d0](https://github.com/nextcloud/mail/commit/04fa7d0d583b491c51cb9a87b357f03912904316))
* **deps:** bump arthurhoaro/favicon from 1.3.4 to v2 ([88a6bf7](https://github.com/nextcloud/mail/commit/88a6bf7f0aade4fb0a153c1e6553c498d19e806d))
* **deps:** bump bytestream/horde-imap-client from 2.32.0 to ^2.33.1 (main) ([#8862](https://github.com/nextcloud/mail/issues/8862)) ([4619663](https://github.com/nextcloud/mail/commit/4619663931caffae0c7da7eb7b0373b1ffcdafc1))
* **deps:** bump cerdic/css-tidy from 2.0.3 to v2.1.0 (main) ([#8889](https://github.com/nextcloud/mail/issues/8889)) ([d88c084](https://github.com/nextcloud/mail/commit/d88c0845b47eb1a41be6fea7f1f6556813584015))
* **deps:** bump christophwurst/kitinerary-bin from 0.3.0 to ^0.4 ([9e152bd](https://github.com/nextcloud/mail/commit/9e152bda26bc3d57c3e4c5b54b2fc0eaad74d9b6))
* **deps:** bump christophwurst/kitinerary-sys from 0.2.0 to ^0.2.1 ([185760b](https://github.com/nextcloud/mail/commit/185760b914a995d0996ae502f8e14043140896a4))
* **deps:** bump ckeditor family from 35.1.0 to v35.4.0 ([ecf545c](https://github.com/nextcloud/mail/commit/ecf545cf9d77c3d73512b4f07c522c9d33837785))
* **deps:** bump ckeditor family from 35.4.0 to v37 ([baa8e33](https://github.com/nextcloud/mail/commit/baa8e33157f57fce5dec66f4e419567e74ff005a))
* **deps:** bump ckeditor family from 37.0.1 to v37.1.0 ([ada9892](https://github.com/nextcloud/mail/commit/ada9892b482c18972cbe291ff2991a67b586122f))
* **deps:** bump core-js from 3.28.0 to ^3.29.0 ([e9fdca5](https://github.com/nextcloud/mail/commit/e9fdca5c6969ac6fc25f8722e2c121c12a3bf6b5))
* **deps:** bump core-js from 3.29.0 to ^3.29.1 ([0ae1b80](https://github.com/nextcloud/mail/commit/0ae1b809645babbe8a881863def49048c2444f98))
* **deps:** bump core-js from 3.29.1 to ^3.30.1 ([a19e752](https://github.com/nextcloud/mail/commit/a19e7528a8b02819debde15b0013a590ee91dc66))
* **deps:** bump core-js from 3.30.1 to ^3.30.2 ([b1f8354](https://github.com/nextcloud/mail/commit/b1f8354aa099f8bfcbc10bbc4960e5525b81f56c))
* **deps:** bump core-js from 3.30.2 to ^3.31.0 (main) ([#8542](https://github.com/nextcloud/mail/issues/8542)) ([3f5cb32](https://github.com/nextcloud/mail/commit/3f5cb32ddec5c767ab647cc17c811409ab499cf6))
* **deps:** bump core-js from 3.31.0 to ^3.31.1 (main) ([#8619](https://github.com/nextcloud/mail/issues/8619)) ([a204a78](https://github.com/nextcloud/mail/commit/a204a789a0f43e09c12f9133aee5937f56fc812c))
* **deps:** bump core-js from 3.31.1 to ^3.32.2 (main) ([#8877](https://github.com/nextcloud/mail/issues/8877)) ([cd75e3c](https://github.com/nextcloud/mail/commit/cd75e3c3170564c4675c6a7a1b89a69032aa9189))
* **deps:** bump core-js from 3.32.2 to ^3.33.0 (main) ([#8921](https://github.com/nextcloud/mail/issues/8921)) ([9591a27](https://github.com/nextcloud/mail/commit/9591a27f717b6b84a15e96c172aa52bba3fda20c))
* **deps:** bump core-js from 3.33.0 to ^3.33.1 (main) ([#8996](https://github.com/nextcloud/mail/issues/8996)) ([1e1e05d](https://github.com/nextcloud/mail/commit/1e1e05d871ea92b2cb427a236ea1df97ef7b1484))
* **deps:** bump core-js from 3.33.1 to ^3.33.2 (main) ([#9039](https://github.com/nextcloud/mail/issues/9039)) ([9f8935f](https://github.com/nextcloud/mail/commit/9f8935f9c8dca1ec1af3a2bbc8435a8a42481b30))
* **deps:** bump dompurify from 2.4.4 to ^2.4.5 ([4666628](https://github.com/nextcloud/mail/commit/466662877a31a3ad9ed2fa69b1eb7cd8a6125e6a))
* **deps:** bump dompurify from 2.4.5 to v3 ([aac1a47](https://github.com/nextcloud/mail/commit/aac1a47b8e3c6b308bf331ab1077283133eb04b6))
* **deps:** bump dompurify from 3.0.1 to ^3.0.2 ([6b5e91f](https://github.com/nextcloud/mail/commit/6b5e91fbeae6539a86e1bcf59381fff19ba019fc))
* **deps:** bump dompurify from 3.0.2 to ^3.0.3 ([36b38fc](https://github.com/nextcloud/mail/commit/36b38fcdee9d1bc54481515d844a2f2a8733e354))
* **deps:** bump dompurify from 3.0.3 to ^3.0.5 (main) ([#8600](https://github.com/nextcloud/mail/issues/8600)) ([bd916f4](https://github.com/nextcloud/mail/commit/bd916f44b1e5efaa73f70b2a37f9270e7565b927))
* **deps:** bump dompurify from 3.0.5 to ^3.0.6 (main) ([#8913](https://github.com/nextcloud/mail/issues/8913)) ([520b22b](https://github.com/nextcloud/mail/commit/520b22bd744086c22c7934ea29ba1fd6f9ca2403))
* **deps:** bump html-to-text from 9.0.4 to ^9.0.5 ([bb50bd3](https://github.com/nextcloud/mail/commit/bb50bd3ee49028ee9882bcad5ddd1b59e94edcaf))
* **deps:** bump iframe-resizer from 4.3.4 to ^4.3.5 ([292a4ed](https://github.com/nextcloud/mail/commit/292a4eda417ec841b61874db5b3ceb0c12f67c4a))
* **deps:** bump iframe-resizer from 4.3.5 to ^4.3.6 ([1258c20](https://github.com/nextcloud/mail/commit/1258c204a8b18b5454b41654089d73075fa6e108))
* **deps:** bump iframe-resizer from 4.3.6 to ^4.3.7 (main) ([#8876](https://github.com/nextcloud/mail/issues/8876)) ([a0e1b75](https://github.com/nextcloud/mail/commit/a0e1b758a5b7b6e3aae9d96c2a2292c0446cf47f))
* **deps:** bump ramda from 0.28.0 to ^0.29.0 ([dc1b797](https://github.com/nextcloud/mail/commit/dc1b797b2e1bd9320b73d3725299c85e3636adde))
* **deps:** bump ramda from 0.29.0 to ^0.29.1 ([a7da9c5](https://github.com/nextcloud/mail/commit/a7da9c57c8666f0192f1fa68f0358e9821263b2b))
* **deps:** bump rubix/ml from 2.3.0 to v2.3.1 ([3f3b8ab](https://github.com/nextcloud/mail/commit/3f3b8abf08855042ff04d779607f30584597dd76))
* **deps:** bump rubix/ml from 2.3.1 to v2.3.2 ([b1d0c39](https://github.com/nextcloud/mail/commit/b1d0c39f0e061caf8d15481f5f67326c5fc428ec))
* **deps:** bump rubix/ml from 2.3.2 to v2.4.0 (main) ([#8878](https://github.com/nextcloud/mail/issues/8878)) ([2bf6339](https://github.com/nextcloud/mail/commit/2bf6339760d4d654883f0f4768ed3a3567755f1c))
* **deps:** bump stylelint from 14.16.1 to v15 ([58cc279](https://github.com/nextcloud/mail/commit/58cc279cc100ebe7a146f970b912839a6f79f608))
* **deps:** bump stylelint from 15.10.1 to ^15.10.2 (main) ([#8652](https://github.com/nextcloud/mail/issues/8652)) ([55071f1](https://github.com/nextcloud/mail/commit/55071f1bfcb319b93be867e2a9993fe945eca7ba))
* **deps:** bump stylelint from 15.10.2 to ^15.10.3 (main) ([#8794](https://github.com/nextcloud/mail/issues/8794)) ([19fb7d1](https://github.com/nextcloud/mail/commit/19fb7d13a55f29a4de1ac60ffacfcbfca1662a75))
* **deps:** bump stylelint from 15.10.3 to ^15.11.0 (main) ([#8972](https://github.com/nextcloud/mail/issues/8972)) ([029a85e](https://github.com/nextcloud/mail/commit/029a85ec6283b5a5f64d8109ba3a086c24213105))
* **deps:** bump stylelint from 15.6.0 to ^15.6.1 ([bb01248](https://github.com/nextcloud/mail/commit/bb012480e1bcc746f2410f6a2c41241609839eb9))
* **deps:** bump stylelint from 15.6.1 to ^15.6.2 ([36919f8](https://github.com/nextcloud/mail/commit/36919f817dc88d104aa7efd63ab571fae7024ab9))
* **deps:** bump stylelint from 15.6.2 to v15.10.1 ([03a1960](https://github.com/nextcloud/mail/commit/03a19607efa299c92c51cbb53df7d75e0392db7f))
* **deps:** bump uuid from 9.0.0 to ^9.0.1 (main) ([#8861](https://github.com/nextcloud/mail/issues/8861)) ([c127802](https://github.com/nextcloud/mail/commit/c1278020abf4b0b2dc42687913d527c02f889279))
* **deps:** bump vue monorepo from 2.7.14 to ^2.7.15 (main) ([#8998](https://github.com/nextcloud/mail/issues/8998)) ([048cfcf](https://github.com/nextcloud/mail/commit/048cfcf180064f8b02fb5be08776055bc4b91e56))
* **deps:** bump webdav from 4.11.2 to ^4.11.3 (main) ([#8832](https://github.com/nextcloud/mail/issues/8832)) ([6a3eb86](https://github.com/nextcloud/mail/commit/6a3eb86ac548e23d7dd032c2553873c8848f0661))
* **deps:** bump webpack to v5.76.0 ([283751c](https://github.com/nextcloud/mail/commit/283751c36c014f0f550a9324870f0f10b7aa5dc2))
* **deps:** pin @ckeditor/ckeditor5-dev-utils from 37.0.1 to 37.0.1 ([97d3f99](https://github.com/nextcloud/mail/commit/97d3f99dcc5a75f1b9d6d71553db877ea5d6dd94))
* **deps:** pin dependencies ([04f90aa](https://github.com/nextcloud/mail/commit/04f90aac8fa8e3406c5678e1176a5eccc167c9cc))
* **deps:** update dependency @ckeditor/ckeditor5-dev-utils to ~33.0.1 ([b6c05fb](https://github.com/nextcloud/mail/commit/b6c05fb41716eecefd6edb7a74907e82c30030bf))
* **deps:** update dependency @ckeditor/ckeditor5-dev-webpack-plugin to ~31.1.13 ([1a6df4d](https://github.com/nextcloud/mail/commit/1a6df4dccbeb528935b57b7823554330cde584c6))
* **deps:** update dependency @nextcloud/calendar-js to ^3.2.0 ([34e890f](https://github.com/nextcloud/mail/commit/34e890f6b140b0d660eb063e54abf5d539aa430c))
* **deps:** update dependency @nextcloud/l10n to ^2.1.0 ([9e02ddf](https://github.com/nextcloud/mail/commit/9e02ddf783442d446081c749e670ac8896b35e67))
* **deps:** update dependency @nextcloud/logger to ^2.5.0 ([63fa8fc](https://github.com/nextcloud/mail/commit/63fa8fcd18fd3be24d59fc8877a52af33956dbf5))
* **deps:** update dependency @nextcloud/router to ^2.0.1 ([640cb16](https://github.com/nextcloud/mail/commit/640cb16318de8b66d8594983696d0326eb04bdc5))
* **deps:** update dependency arthurhoaro/favicon to ^1.3.3 ([3dd40d9](https://github.com/nextcloud/mail/commit/3dd40d9c983d230257c26033d56c609a885b2834))
* **deps:** update dependency bamarni/composer-bin-plugin to ^1.8.2 ([72a6c3d](https://github.com/nextcloud/mail/commit/72a6c3da4051f6fbe80dcf5f9fbca60e8e6a7902))
* **deps:** update dependency bytestream/horde-exception to ^2.2.0 ([c6a22fb](https://github.com/nextcloud/mail/commit/c6a22fb5145f96cc6f0f1583b4a7712fe76dd5aa))
* **deps:** update dependency bytestream/horde-imap-client to ^2.32.0 ([fd710ca](https://github.com/nextcloud/mail/commit/fd710caa1bc5c8e1d0273c50ad1af779e3779262))
* **deps:** update dependency bytestream/horde-mail to ^2.7.1 ([e7f928a](https://github.com/nextcloud/mail/commit/e7f928aa0445e360a6c8148d3cd07b87c920b285))
* **deps:** update dependency bytestream/horde-mime to ^2.13.0 ([9ba0faa](https://github.com/nextcloud/mail/commit/9ba0faaf21c7a488d7bd68b659d0bf0792ae4b57))
* **deps:** update dependency bytestream/horde-stream to ^1.7.1 ([32dd650](https://github.com/nextcloud/mail/commit/32dd6505b093c91c688231f6297147d2f6462220))
* **deps:** update dependency bytestream/horde-stringprep to ^1.2.1 ([6899089](https://github.com/nextcloud/mail/commit/6899089b54536f6887ac0ed8fb0bfd85c64e3dbe))
* **deps:** update dependency bytestream/horde-support to ^2.4.0 ([0815416](https://github.com/nextcloud/mail/commit/0815416339873da5fcac33742d2e9564311a71c4))
* **deps:** update dependency bytestream/horde-text-filter to ^2.5.0 ([c3e551a](https://github.com/nextcloud/mail/commit/c3e551ad07f1cfd0bae89b503526807c8d7dab5f))
* **deps:** update dependency bytestream/horde-util to ^2.7.0 ([3189a16](https://github.com/nextcloud/mail/commit/3189a1662e5fc3473cb517a0bdc94d45773d154c))
* **deps:** update dependency core-js to ^3.28.0 ([6024f02](https://github.com/nextcloud/mail/commit/6024f025b649fe714a36cd4544c706868e8cf403))
* **deps:** update dependency dompurify to ^2.4.4 ([f5e1f7a](https://github.com/nextcloud/mail/commit/f5e1f7a322fe3324342f12a92c6df41352713950))
* **deps:** update dependency html-to-text to ^9.0.4 ([8cd5302](https://github.com/nextcloud/mail/commit/8cd53027c1e893bcb5f3dc32cc03b3ccd8a85943))
* **deps:** update dependency html2text/html2text to ^4.3.1 ([e7c6575](https://github.com/nextcloud/mail/commit/e7c65752296babeb30fb2ffce4d9be7755cff9e4))
* **deps:** update dependency iframe-resizer to ^4.3.4 ([b0b5368](https://github.com/nextcloud/mail/commit/b0b536802116bc562b89b9e849253b34c98b0427))
* **deps:** update dependency js-base64 to ^3.7.5 ([e0d0502](https://github.com/nextcloud/mail/commit/e0d0502a0f6c943022987ebafb70dd971557a0b0))
* **deps:** update dependency nextcloud/horde-smtp to ^1.0.2 ([de218de](https://github.com/nextcloud/mail/commit/de218de8faf08072fd032ab7516efbd07f3b1969))
* **deps:** update dependency sabberworm/php-css-parser to ^8.4.0 ([18dc8ca](https://github.com/nextcloud/mail/commit/18dc8cacc7d8d2d1c20f29e89a3f377276be0550))
* **deps:** Update voku/* to fix PHP8.2 warnings ([5b816be](https://github.com/nextcloud/mail/commit/5b816be463bfb11b6306b33f89bb293930028150))
* **deps:** Update wamania/php-stemmer and voku/portable-utf8 ([f176956](https://github.com/nextcloud/mail/commit/f176956aff7d299dc148b4865fccc0792be99556))
* downgrade nextcloud/vue to 7.8.0 to fix envelope list ([7c7da66](https://github.com/nextcloud/mail/commit/7c7da66a3704846de3b5ab29ab3ba1f5d2fc3ce5))
* **drafts:** delete old draft when saving new version ([d7a9370](https://github.com/nextcloud/mail/commit/d7a93709b8af95a1a153f805bf518bb4c498c201))
* drop index on mail_messages_retention.message_id ([a884ebf](https://github.com/nextcloud/mail/commit/a884ebf2ea187c78c2d8a0837bc848c15a8b42e9))
* drop unique index on mail_messages_snoozed.message_id ([d7e397e](https://github.com/nextcloud/mail/commit/d7e397e5844d47a23bb8cfa339560b76ac995049))
* endless loop on mailbox initialization ([0048e40](https://github.com/nextcloud/mail/commit/0048e4002cf6c91680c8855b2a41c91708d85e1c))
* **envelope menu:** prevent modals from closing automatically ([b0209f1](https://github.com/nextcloud/mail/commit/b0209f1aae8190812fa07ed275d44fd80e352c08))
* handle attachments without transfer encoding properly ([8c3c248](https://github.com/nextcloud/mail/commit/8c3c248c585ba8da036cd8bc3cc2cdfc79ad02f3))
* handling of envelope fetch error messages ([d4a5e8e](https://github.com/nextcloud/mail/commit/d4a5e8e9c697ad27c0c63f81e2872d33cfef3cb1))
* Harden outbox/draft message retrieval of shared storage ([2eaa6eb](https://github.com/nextcloud/mail/commit/2eaa6eb145a6f856c402d71d4fe61869815ec6f3))
* html-entitites via mb_convert_encoding was deprecated with php 8.2 ([71490a0](https://github.com/nextcloud/mail/commit/71490a0b02bbc0fd8844a5c39d44e609f4448986))
* **i19n:** Changed grammar ([7a36cdb](https://github.com/nextcloud/mail/commit/7a36cdbbd2c02fa7254a6d53e28715bf827daec5))
* **imap:** Chunk MessageMapper::findByIds by command length ([768d8f8](https://github.com/nextcloud/mail/commit/768d8f8ffc505c587686a13d97dbef017aaf23c7))
* **imap:** Chunk UIDs by string length ([df9e386](https://github.com/nextcloud/mail/commit/df9e386bdd4e9b1d483acd07a94a9b04c6ac5dc2))
* **imap:** Ignore no select mailboxes for MYRIGHTS ([426d51f](https://github.com/nextcloud/mail/commit/426d51f105d4103435a0a0875e25a0a635d33adf))
* **imap:** Ignore non existent mailboxes (again) ([e5e6402](https://github.com/nextcloud/mail/commit/e5e640209fb140e6ff97b7bfaccd704801563764))
* **imap:** Log exception of failed namespace fetch ([74159b2](https://github.com/nextcloud/mail/commit/74159b28a631567e6aa4582c09d84551e3a45ae1))
* **imap:** Only fetch mailbox STATUS once ([9582004](https://github.com/nextcloud/mail/commit/9582004b27320a73ffe701e3fba6db9a2354ace3))
* **mailbox cache:** Fix mailbox cache sync scope of current mailbox ([4d7c52d](https://github.com/nextcloud/mail/commit/4d7c52dc7069f7b940da31166cdfbede836a3fca))
* **mailto:** show empty thread view on handler ([43bdb38](https://github.com/nextcloud/mail/commit/43bdb38ee501d3e884ac275b5dba4141643d1627))
* **mailvelope:** hide the missing pgp key warning when mailevelope is disabled again ([ef2481f](https://github.com/nextcloud/mail/commit/ef2481f8b7bf7124fafc08ee4e36a5902828693f))
* make nested toolbar working for signature editor ([8c0965c](https://github.com/nextcloud/mail/commit/8c0965c775ab672cf1a2c24f161bad35da71da4c))
* Make no sent mailbox configurged exception readable ([7109f99](https://github.com/nextcloud/mail/commit/7109f998fa34e1920b917c1fb1e8859b957ba112))
* Merge overlapping recipient popovers ([c2925f1](https://github.com/nextcloud/mail/commit/c2925f143385f6a7e0f76a3108e4173c7e1ef7a0))
* **message-filter:** Show starred messages in Favourites again ([465d4e5](https://github.com/nextcloud/mail/commit/465d4e5d52d5cc847523641b554911095d2011cd))
* move to.exact route option to a prop ([a10117c](https://github.com/nextcloud/mail/commit/a10117ced60837c8993f1e4f1b0a84a81f0d6f9d))
* **outbox:** select correct account/alias when opening messages ([2471880](https://github.com/nextcloud/mail/commit/247188068f2c364939de10bfce92d25a93c590eb))
* **php:** Fix ProvisioningMiddleware method return type ([aae086c](https://github.com/nextcloud/mail/commit/aae086cbcb408764d5c8279e17d4fe87f358248d))
* Position thread envelope icons relative to avatar ([ae619aa](https://github.com/nextcloud/mail/commit/ae619aa46b950858b4bcff0ad545a4955f0c8d3e))
* **preprocessing:** chunk message query ([62a1c98](https://github.com/nextcloud/mail/commit/62a1c98a83677b937dff8f890acd9db74e5c349a))
* **provisioning:** Clear cache before returning ([961533d](https://github.com/nextcloud/mail/commit/961533db6b7d7633638d52cc862b638830929e64))
* **provisioning:** Clear config cache after every mutation ([b6f7073](https://github.com/nextcloud/mail/commit/b6f707350de39c07728ab46f84e73d16c52fdc17))
* **provisioning:** Return database ID of new configs ([81f35a2](https://github.com/nextcloud/mail/commit/81f35a2990c52c9aeda5b53ed48f34044a0d1beb))
* **proxy:** Add image proxy rate limit ([18f886c](https://github.com/nextcloud/mail/commit/18f886c37bd48db00087143ae012e37405559c70))
* **quota:** Rename placeholder and fix desktop notification ([cc87c54](https://github.com/nextcloud/mail/commit/cc87c54f02f6d084e7f3bd1ee7f1b3eecc15e515))
* **Quota:** set job time insensitive and lower interval ([0e7f635](https://github.com/nextcloud/mail/commit/0e7f63572d47f6db021b22a333c29e0cff6ef951))
* Rate-limit IMAP auth if the password is wrong ([6528dec](https://github.com/nextcloud/mail/commit/6528dec049e31b7718b9b03d08f0d672c84fb695))
* regressions from ACL pulls ([6cde824](https://github.com/nextcloud/mail/commit/6cde82485907ddeb37c8edea497ebee9bd22fc45))
* **retention:** properly clean orphans ([c99577d](https://github.com/nextcloud/mail/commit/c99577dccbccd39725dc29aba19e7b7c84ec454c))
* Revert empty array checks in Horde Cache ([b780e7e](https://github.com/nextcloud/mail/commit/b780e7ea30f9db70c195d89a0de7307dc15523df))
* saving preferences not extracting the returned value properly ([abe3205](https://github.com/nextcloud/mail/commit/abe3205d81848faeed9d95d63685a4289cd8e570))
* **search:** Fix combining IMAP and DB search results ([3aabd7a](https://github.com/nextcloud/mail/commit/3aabd7a2a369ba4ab6f766d501045e959bdc6d5f))
* **search:** Limit recipient joins to their types ([1bbb44b](https://github.com/nextcloud/mail/commit/1bbb44b6a888c697e5e241cd8abffa694f53c844))
* **search:** URL-encode all parameters to preserve special characters ([1ef331c](https://github.com/nextcloud/mail/commit/1ef331c2707a1cf04183340ad78c067b3fbc4097))
* **search:** Use corresponding table alias for recipient search ([2270a93](https://github.com/nextcloud/mail/commit/2270a931b5af7f2902b256a1471b2a251a917bfb))
* **sender-details:** show contact names again ([b448594](https://github.com/nextcloud/mail/commit/b4485947b642af3b3751372ed0382808496db975))
* **settings:** fix account settings modal close button ([dfbfaa3](https://github.com/nextcloud/mail/commit/dfbfaa3de38c5faf5a3040db72466ed2e0820c2d))
* **setup:** Fix sending password for OAUTH accounts ([871ffc9](https://github.com/nextcloud/mail/commit/871ffc9b890555718d126b8e896ed0072acac72e))
* **setup:** Fix storing password when we don't expect one ([964f665](https://github.com/nextcloud/mail/commit/964f665f1a935896a41f31b49916ad0facbc42b7))
* **setup:** Rate limit auto config attempts ([a82b8ab](https://github.com/nextcloud/mail/commit/a82b8ab9cba4b17c0fdcd0a4ae4b2ac7744692cd))
* share enumeration constraints on autocomplete ([1f4ad67](https://github.com/nextcloud/mail/commit/1f4ad67c6a23f053a8b8a3a3c669eabaf1753f49))
* **sieve:** load sieve scipt on open settings ([5a7a04f](https://github.com/nextcloud/mail/commit/5a7a04f69f4ba8025bef4d68c64967c70eb2419e))
* **sieve:** show feedback on syntax error ([3443da7](https://github.com/nextcloud/mail/commit/3443da78be8186fd12a1af94227afe607ef9fb25))
* **smime:** add missing primary key to certificate table ([59e7728](https://github.com/nextcloud/mail/commit/59e77285e31e1d71f69763171e473dd7fed48b77))
* **smime:** add missing ReturnTypeWillChange annotation ([6607f4d](https://github.com/nextcloud/mail/commit/6607f4df966a1557ac69c3dc4189e616fc0c9768))
* **smime:** handle certificates with no emailAddress field ([3490178](https://github.com/nextcloud/mail/commit/3490178e3a5a2f96f383da297bcedf0bb83c789e))
* **smime:** handle PKCS12 stores with multiple certificates ([1c445d0](https://github.com/nextcloud/mail/commit/1c445d0070e3562afff085fa302901305db8d0be))
* **smime:** set primary key in first migration ([3a19298](https://github.com/nextcloud/mail/commit/3a1929879ad5fe190f6180c0d271ac9272e65e49))
* **snooze:** Add cleanup orphan db entries ([bd184dd](https://github.com/nextcloud/mail/commit/bd184ddba9badf7cb808ee1143989b08996f1427))
* **Snooze:** Add unsnooze action ([3f5f9dd](https://github.com/nextcloud/mail/commit/3f5f9ddd4ab193d0790a6bc88fd13c42f38ed17d))
* **Snooze:** Allow snoozing gmail messages ([0a98404](https://github.com/nextcloud/mail/commit/0a984048ccdac67ac8bd0be0dd2e1a155ebd5bbd))
* **snooze:** create snooze mailbox on first snooze ([d38e426](https://github.com/nextcloud/mail/commit/d38e4265d6de3f9d38fc386bedfc08cd8be4b733))
* **snooze:** force sync of snooze mailbox ([4afdafc](https://github.com/nextcloud/mail/commit/4afdafcf1c802fff1b119b1ad073a8f4c1425c95))
* **Snooze:** Move the message back to src mailbox on wake ([c5e2bee](https://github.com/nextcloud/mail/commit/c5e2bee1e463b2f8c2986837e939e42ec282c357))
* **Snooze:** some minor changes ([326d48f](https://github.com/nextcloud/mail/commit/326d48fd85a2e6cafe6b27f63f0fb48976ae162f))
* **Snooze:** Sort snooze mailbox as specialUse ([ad6b723](https://github.com/nextcloud/mail/commit/ad6b723e18f16c879b47d5dd051d0fe67718bb98))
* **strings:** Explicit set/unset tag in TagModal ([51bc6a2](https://github.com/nextcloud/mail/commit/51bc6a2b221f7c7028079e0ad1584371357d6b94))
* **strings:** Placeholders in SearchMessage comp ([80f7108](https://github.com/nextcloud/mail/commit/80f710835fa546105150de6aad5b8c4fe2612ea9))
* **sync:** mailboxes not being synced due to short circuiting ([7c2c806](https://github.com/nextcloud/mail/commit/7c2c8063c8f7a4abb57ceb5e351efe1e8fe6e882))
* **sync:** return if headers couldn't be parsed ([998bf34](https://github.com/nextcloud/mail/commit/998bf34b5c6f36d46c5e96237a79b77d9a09c737))
* **tags:** Fix multiple tags with same label ([3773d0b](https://github.com/nextcloud/mail/commit/3773d0bcd263ac871d4bc518b4c18df6ecb2993b))
* **tags:** Hide "Has Cal" tag ([87d3aa3](https://github.com/nextcloud/mail/commit/87d3aa3a54265e4aed44e0b561974c8a9a805a50))
* **unsubscribe:** fix button style ([9142ada](https://github.com/nextcloud/mail/commit/9142ada5224cb23305f498cc709fd29395617471))
* update interface to match implementation ([55f6c7e](https://github.com/nextcloud/mail/commit/55f6c7e131fa43eb9adde08df9343b2aa3cbb048))
* update mocked time for new job interval ([1b83193](https://github.com/nextcloud/mail/commit/1b8319324eb1adcbb96c8f40d908763d483e109b))
* use api to read input value ([89b3f9c](https://github.com/nextcloud/mail/commit/89b3f9ccc00dba84d7adb84684ed44f72749fe10))
* **XOAUTH2:** Defer OAUTH account detection ([df69d19](https://github.com/nextcloud/mail/commit/df69d19ed22a6c7613c1843d931398c62c12b739))


### Features

* **acl:** check delete acl for move operation ([8d7a80b](https://github.com/nextcloud/mail/commit/8d7a80b8b1908244daa98b67f08f7eb7d46010ae))
* **acl:** respect acl for MailboxInlinePicker ([83ff894](https://github.com/nextcloud/mail/commit/83ff89433031be3b0ea5953e302f9d88a2ef7b6d))
* **acl:** Use shared folder icon for shared mailboxes ([c0687bf](https://github.com/nextcloud/mail/commit/c0687bf5f885e35f56a4ebc75cdd0c8520866eb0))
* add snooze mvp ([e16b6a7](https://github.com/nextcloud/mail/commit/e16b6a75a4f5e24deacaa5a278d32f65062746f9))
* add utility mailboxHasRights ([08d08bb](https://github.com/nextcloud/mail/commit/08d08bb6ba888b7277f8030f98d25316587a3e29))
* Allow a configurable background sync interval ([89e009e](https://github.com/nextcloud/mail/commit/89e009ea22f1800008a9f12122d1b6392c5d2954))
* **autoresponder:** implement subject placeholder ([42cae42](https://github.com/nextcloud/mail/commit/42cae425b6217c1173662db6aa1d3ca040a3f4a1)), closes [#7216](https://github.com/nextcloud/mail/issues/7216)
* **classification:** refactor IExtractor::extractor ([1790f01](https://github.com/nextcloud/mail/commit/1790f01ba89d53e30730ce6bfc74e4db8d70d963))
* compatibility layer for legacy exceptions ([118671f](https://github.com/nextcloud/mail/commit/118671f4d5d85f794f413592509cb7b23615777c))
* delete tags ([50f0772](https://github.com/nextcloud/mail/commit/50f07725796317b00928c47e217f2c235eb37d69))
* **deps:** Add Nextcloud 27 support ([aa32a2c](https://github.com/nextcloud/mail/commit/aa32a2c0b0fccead9cfb045085095bf0b3fc7613))
* **deps:** Add Nextcloud 28 support ([6cc4d93](https://github.com/nextcloud/mail/commit/6cc4d930f935a717b505d1245ff41abaf92fab0e))
* Easy unsubscribe from lists with http unsubscribe header ([491970a](https://github.com/nextcloud/mail/commit/491970abb12da520426b7a755f018281499bd35d))
* Easy unsubscribe from lists with mailto unsubscribe header ([dc30fa6](https://github.com/nextcloud/mail/commit/dc30fa60adc173993c82436c24e71b184d5bc7f4))
* exclude envelopes from junk from threading view ([4ddd3f6](https://github.com/nextcloud/mail/commit/4ddd3f635b10d082a39347c7d407fbbbd171e2af))
* hide mailboxes when the user is not allowed to move something there ([fdca17f](https://github.com/nextcloud/mail/commit/fdca17fba11943da382cd8b56aac673fa5fc50cb))
* **imap:** Persist if mailbox is shared or not ([4c27112](https://github.com/nextcloud/mail/commit/4c271120ff564c1ff9e728465c3d82bf92fa57c4))
* implement trash retention ([de09050](https://github.com/nextcloud/mail/commit/de09050a3a03a3a762250566baa1c99ca400cf58))
* load active sieve script on demand ([1a7fbc3](https://github.com/nextcloud/mail/commit/1a7fbc39fc791b175659250a5e24ed6a843dd418))
* **mailbox sharing:** Read, cache and expose my ACL rights ([76d7d7c](https://github.com/nextcloud/mail/commit/76d7d7c9564000c9c52e7c43f7897458f326f34e))
* move messages to junk folder ([45c5ab9](https://github.com/nextcloud/mail/commit/45c5ab9277ba50b2499ca05e7bf3e568d3ea1a44))
* **occ:** Add ML prediction command ([98607e2](https://github.com/nextcloud/mail/commit/98607e26237d7c58ec5156421697b6a8ba3e7956))
* One-click unsubscribe ([f2b61b3](https://github.com/nextcloud/mail/commit/f2b61b383b95cecaafd2fc078aa91999d8feb8f2))
* parse mailto addresses ([6261efc](https://github.com/nextcloud/mail/commit/6261efcf2feffd37e0b11c6f2bc992235b9a0411))
* plugin to insert smart picker links ([f34f69b](https://github.com/nextcloud/mail/commit/f34f69b3ab8d0be424cad49afbd70e8a0b93fd04))
* remove cast to int ([fa5830b](https://github.com/nextcloud/mail/commit/fa5830b43af6bbea2622e5837d39a46aba1a4630))
* remove toggle for move junk ([fd1437b](https://github.com/nextcloud/mail/commit/fd1437b7a2252e6cf7f62ac5775f2bc3e3f019fa))
* Rework draft handling front-end ([f1f757e](https://github.com/nextcloud/mail/commit/f1f757e57bcf1fce74fa202c8e261eceb79a0dd4))
* **search:** Match recipient labels too ([102a070](https://github.com/nextcloud/mail/commit/102a07060619432324729d7a50a56f7c5d5dfb91))
* **search:** Use case-independent wildcard matches for recipients ([8955638](https://github.com/nextcloud/mail/commit/89556386b4a21fe37d879f93735caa95500342fe))
* send multiple flags in a single request ([95319c0](https://github.com/nextcloud/mail/commit/95319c043bbafa32228b69fc0fa8626d056f31e8))
* set app name for mail ([8005431](https://github.com/nextcloud/mail/commit/8005431d91a37d47223fbcd6a65a19790c6af6c1))
* **settings:** add title to account settings modal ([9bd0f9f](https://github.com/nextcloud/mail/commit/9bd0f9f6bb8a43855cf0a885f6cac542984ce1af))
* **smime:** decrypt incoming messages ([6fcb907](https://github.com/nextcloud/mail/commit/6fcb90796f4d0088d576aa56ada50bcc36b6ffc0))
* **smime:** encrypt messages ([9c568b5](https://github.com/nextcloud/mail/commit/9c568b5e25d6f3eaf09d556e09825d5983d02077))
* **smime:** import pkcs12 certificates ([5a1428a](https://github.com/nextcloud/mail/commit/5a1428ac3023ad93deedadf6565a8d6d8a643cbd))
* **smime:** import smime certificates ([4c35589](https://github.com/nextcloud/mail/commit/4c35589f7cd52ca24cfec3b5630fbdc43d67e81d))
* **smime:** show a warning when a signature is not verified ([e305db8](https://github.com/nextcloud/mail/commit/e305db89ac0b0480cd66cf105ec8dc6925700f73))
* **smime:** sign outgoing emails ([c0db433](https://github.com/nextcloud/mail/commit/c0db433d75ec01b95fcbf629d6e6ceaf43ab57ec))
* **smime:** verify signature of encrypted messages ([1efd801](https://github.com/nextcloud/mail/commit/1efd8013bcb241df128b1a5894308abe44e18edd))
* **smime:** verify signed messages ([3ab22fa](https://github.com/nextcloud/mail/commit/3ab22fade847175938b4a39590bb6c63100461e0))
* **snooze:** Disable snooze on AJAX cron ([49725af](https://github.com/nextcloud/mail/commit/49725af3a9365237168a15d4d11f3ab291d69bdd))
* **unsubscribe:** validate dkim signature for one click unsubscribe ([448dabd](https://github.com/nextcloud/mail/commit/448dabd64427483f4bc3068c133ef20263e3ef6e))
* use proper json response for getDkim ([35d824d](https://github.com/nextcloud/mail/commit/35d824dca070218bd492f118af431b9e841bff3f))


### Performance Improvements

* **autoloader:** Use Composer's authoritative classmap ([1e28bc6](https://github.com/nextcloud/mail/commit/1e28bc60db0c0c3dac537b2422d37185299c2d4e))
* **dashboard:** implement widget item api v2 ([19f21af](https://github.com/nextcloud/mail/commit/19f21af9914bc7cd338dc37e391bea75fb272aa3))
* **frontend:** Load NewMessageModal async ([ab26e4b](https://github.com/nextcloud/mail/commit/ab26e4bb359c5fe9edd3f167ee0dd3e097904723))
* **frontend:** Load the account settings modal async ([f7949b3](https://github.com/nextcloud/mail/commit/f7949b32320fc86b203a5ea8484deb00a9c0e907))
* **imap:** Reduce number of STATUS commands for background mailbox sync ([f4b01d9](https://github.com/nextcloud/mail/commit/f4b01d9fa8adee1825abcc1c3a32268dc98c4856))
* **PHP:** Use static closures where possible ([e02a205](https://github.com/nextcloud/mail/commit/e02a2051f517a10b9f0e521ce03759ed6652a3e7))


### Reverts

* Revert "improve message preview" ([04f1842](https://github.com/nextcloud/mail/commit/04f1842f105e4a57a4fdd9d16db4f5743dd054ce))
* Revert "fix(deps): update dependency @nextcloud/vue to ^7.7.0" ([a5568e2](https://github.com/nextcloud/mail/commit/a5568e2cd49a8ef4ceb59dc6ee11f3bbff56b182))
* Revert "chore(deps): Enable renovate bumps on main" ([255efb7](https://github.com/nextcloud/mail/commit/255efb7902349152cda31fa98fd1c711d6107393))
* Revert "Add Provision info to occ account:export command" ([260dc4e](https://github.com/nextcloud/mail/commit/260dc4e2f9e09740a483e092fa5ef897f4adc56b))
* Revert "Explicitly specify Postgres 14 as NC25 isn't compatible with Postgres 15" ([370c29e](https://github.com/nextcloud/mail/commit/370c29e27dc8c6f12aee4132df874f6792c20e85))



# [2.0.0-RC1](https://github.com/nextcloud/mail/compare/v2.0.0-beta.7...v2.0.0-RC1) (2022-09-26)



# [2.0.0-beta4](https://github.com/nextcloud/mail/compare/v2.0.0-beta3...v2.0.0-beta4) (2022-09-08)



# [2.0.0-beta3](https://github.com/nextcloud/mail/compare/v2.0.0-beta1...v2.0.0-beta3) (2022-09-06)



# [2.0.0-beta1](https://github.com/nextcloud/mail/compare/v1.14.0-beta1...v2.0.0-beta1) (2022-09-05)


### Reverts

* Revert "Update vue to 5.4.0" ([970bcc4](https://github.com/nextcloud/mail/commit/970bcc409e60f4abc6d0bf628cd5d60cd8995011))



# [1.13.0-beta3](https://github.com/nextcloud/mail/compare/v1.13.0-beta1...v1.13.0-beta3) (2022-05-23)


### Reverts

* Revert "Check account for currentness before reprovisioning it" ([27fe297](https://github.com/nextcloud/mail/commit/27fe2975aac226aad344d7a54b0858d136565d91))



# [1.12.0-rc.1](https://github.com/nextcloud/mail/compare/v1.11.0...v1.12.0-rc.1) (2022-04-14)


### Reverts

* Revert "Add more logging to IMAP to DB conversion" ([9ed5c3b](https://github.com/nextcloud/mail/commit/9ed5c3b2332137461d77da8b30cb66b02068a5ee))



# [1.11.0](https://github.com/nextcloud/mail/compare/v1.11.0-rc1...v1.11.0) (2021-11-29)



# [1.11.0-rc1](https://github.com/nextcloud/mail/compare/v1.10.0-RC.1...v1.11.0-rc1) (2021-11-18)


### Bug Fixes

* handle invalid imap message id ([b2cdc5a](https://github.com/nextcloud/mail/commit/b2cdc5a8ac1a061ed9521274d92a548074a0e1ca))



# [1.10.0-RC.1](https://github.com/nextcloud/mail/compare/v1.10.0-alpha.7...v1.10.0-RC.1) (2021-06-22)



# [1.10.0-alpha.7](https://github.com/nextcloud/mail/compare/v1.10.0-alpha.6...v1.10.0-alpha.7) (2021-06-10)



# [1.10.0-alpha.6](https://github.com/nextcloud/mail/compare/v1.10.0-alpha.4...v1.10.0-alpha.6) (2021-06-01)



# [1.9.0](https://github.com/nextcloud/mail/compare/v1.9.0-alpha3...v1.9.0) (2021-03-03)



# [1.9.0-alpha3](https://github.com/nextcloud/mail/compare/v1.9.0-alpha2...v1.9.0-alpha3) (2021-03-01)



# [1.8.0](https://github.com/nextcloud/mail/compare/v1.7.0...v1.8.0) (2021-01-20)



# [1.7.0](https://github.com/nextcloud/mail/compare/v1.6.0...v1.7.0) (2020-11-11)



# [1.6.0](https://github.com/nextcloud/mail/compare/v1.5.0...v1.6.0) (2020-11-04)


### Reverts

* Revert "Bump @ckeditor/ckeditor5-editor-balloon from 23.0.0 to 23.1.0" ([fb1235c](https://github.com/nextcloud/mail/commit/fb1235cba31b12519f6b884e2774067eefe2a332))
* Revert "Bump @ckeditor/ckeditor5-alignment from 23.0.0 to 23.1.0" ([f052364](https://github.com/nextcloud/mail/commit/f0523642f312727da08de1d5703992dd936868cf))
* Revert "Bump @ckeditor/ckeditor5-block-quote from 23.0.0 to 23.1.0" ([edb4035](https://github.com/nextcloud/mail/commit/edb403518a06ec1ae47b5be9e070584f42b545ce))
* Revert "Bump @ckeditor/ckeditor5-heading from 23.0.0 to 23.1.0" ([1a4c331](https://github.com/nextcloud/mail/commit/1a4c33165912d068d3003b3a6d859d9c8ae47682))



# [1.5.0](https://github.com/nextcloud/mail/compare/v1.5.0-rc2...v1.5.0) (2020-10-02)



# [1.5.0-rc2](https://github.com/nextcloud/mail/compare/v1.5.0-rc1...v1.5.0-rc2) (2020-10-02)



# [1.5.0-rc1](https://github.com/nextcloud/mail/compare/v1.5.0-beta3...v1.5.0-rc1) (2020-09-29)



# [1.5.0-beta2](https://github.com/nextcloud/mail/compare/v1.5.0-beta1...v1.5.0-beta2) (2020-09-22)



# [1.5.0-beta1](https://github.com/nextcloud/mail/compare/v1.5.0-alpha3...v1.5.0-beta1) (2020-09-22)



# [1.4.0-rc1](https://github.com/nextcloud/mail/compare/v1.4.0-beta2...v1.4.0-rc1) (2020-06-04)



# [1.4.0-beta2](https://github.com/nextcloud/mail/compare/v1.4.0-beta1...v1.4.0-beta2) (2020-05-26)



# [1.4.0-beta1](https://github.com/nextcloud/mail/compare/v1.3.3...v1.4.0-beta1) (2020-05-20)



## [1.3.3](https://github.com/nextcloud/mail/compare/v1.3.2...v1.3.3) (2020-04-21)



## [1.3.2](https://github.com/nextcloud/mail/compare/v1.3.1...v1.3.2) (2020-04-16)



## [1.3.1](https://github.com/nextcloud/mail/compare/v1.3.0...v1.3.1) (2020-04-16)



# [1.3.0-beta1](https://github.com/nextcloud/mail/compare/v1.1.2...v1.3.0-beta1) (2020-02-11)



## [1.1.2](https://github.com/nextcloud/mail/compare/v1.1.1...v1.1.2) (2020-01-30)



## [1.1.1](https://github.com/nextcloud/mail/compare/v1.1.0...v1.1.1) (2020-01-27)



# [1.1.0](https://github.com/nextcloud/mail/compare/v1.0.0...v1.1.0) (2020-01-27)



# [1.0.0](https://github.com/nextcloud/mail/compare/v0.21.1...v1.0.0) (2020-01-17)



## [0.21.1](https://github.com/nextcloud/mail/compare/v0.21.0...v0.21.1) (2020-01-07)



# [0.21.0](https://github.com/nextcloud/mail/compare/v0.20.3...v0.21.0) (2019-12-17)



## [0.20.3](https://github.com/nextcloud/mail/compare/v0.20.2...v0.20.3) (2019-12-16)



## [0.20.2](https://github.com/nextcloud/mail/compare/v0.20.1...v0.20.2) (2019-12-13)



## [0.20.1](https://github.com/nextcloud/mail/compare/v0.20.0...v0.20.1) (2019-12-09)



## [0.19.1](https://github.com/nextcloud/mail/compare/v0.19.0...v0.19.1) (2019-12-03)



# [0.19.0](https://github.com/nextcloud/mail/compare/v0.18.1...v0.19.0) (2019-11-25)



## [0.18.1](https://github.com/nextcloud/mail/compare/v0.18.0...v0.18.1) (2019-11-04)



# [0.18.0](https://github.com/nextcloud/mail/compare/v0.18.0-RC1...v0.18.0) (2019-10-28)


### Reverts

* Revert "Bump @ckeditor/ckeditor5-basic-styles from 11.1.4 to 15.0.0" ([7f97125](https://github.com/nextcloud/mail/commit/7f97125453a21685aafb344796fe36cbc907d73a))
* Revert "Bump @ckeditor/ckeditor5-build-balloon from 12.4.0 to 15.0.0" ([c8e4831](https://github.com/nextcloud/mail/commit/c8e48311daa8afab9ba7e43c14988e15a070fb4e))
* Revert "Bump @ckeditor/ckeditor5-essentials from 11.0.5 to 15.0.0" ([6a514cf](https://github.com/nextcloud/mail/commit/6a514cf2b731afbc59b3813ca0d72ead8ccad174))



# [0.17.0](https://github.com/nextcloud/mail/compare/v0.16.0...v0.17.0) (2019-09-02)



# [0.16.0](https://github.com/nextcloud/mail/compare/v0.15.5...v0.16.0) (2019-08-29)



## [0.15.5](https://github.com/nextcloud/mail/compare/v0.15.4...v0.15.5) (2019-08-28)



## [0.15.4](https://github.com/nextcloud/mail/compare/v0.15.3...v0.15.4) (2019-08-26)



## [0.15.3](https://github.com/nextcloud/mail/compare/v0.15.2...v0.15.3) (2019-08-26)



# [0.12.0-RC1](https://github.com/nextcloud/mail/compare/v0.12.0-beta5...v0.12.0-RC1) (2019-03-08)



# [0.12.0-RC2](https://github.com/nextcloud/mail/compare/v0.12.0-RC1...v0.12.0-RC2) (2019-03-27)



# [0.12.0-RC1](https://github.com/nextcloud/mail/compare/v0.12.0-beta5...v0.12.0-RC1) (2019-03-08)



# [0.12.0-beta4](https://github.com/nextcloud/mail/compare/v0.12.0-beta2...v0.12.0-beta4) (2019-03-01)


### Reverts

* Revert "Remove lock bot config temporarily" ([57b9771](https://github.com/nextcloud/mail/commit/57b977175dde6fde71fd06e38ddd29b2470b2b6c))



# [0.12.0-alpha3](https://github.com/nextcloud/mail/compare/v0.12.0-alpha2...v0.12.0-alpha3) (2018-11-13)



# [0.12.0-alpha3](https://github.com/nextcloud/mail/compare/v0.12.0-alpha2...v0.12.0-alpha3) (2018-11-13)



# [0.11.0-beta1](https://github.com/nextcloud/mail/compare/v0.10.0...v0.11.0-beta1) (2018-10-16)



# [0.10.0-rc1](https://github.com/nextcloud/mail/compare/v0.10.0-beta1...v0.10.0-rc1) (2018-08-21)



# [0.10.0-beta1](https://github.com/nextcloud/mail/compare/v0.9.0...v0.10.0-beta1) (2018-08-20)



# [0.9.0-rc1](https://github.com/nextcloud/mail/compare/v0.9.0-beta3...v0.9.0-rc1) (2018-08-08)



# [0.9.0-beta1](https://github.com/nextcloud/mail/compare/v0.8.3...v0.9.0-beta1) (2018-08-03)



## [0.8.3-alpha1](https://github.com/nextcloud/mail/compare/v0.8.2...v0.8.3-alpha1) (2018-07-24)



## [0.8.2-alpha3](https://github.com/nextcloud/mail/compare/v0.8.2-alpha2...v0.8.2-alpha3) (2018-06-26)



## [0.8.2-alpha2](https://github.com/nextcloud/mail/compare/v0.8.1...v0.8.2-alpha2) (2018-06-26)



# [0.8.0-alpha1](https://github.com/nextcloud/mail/compare/v0.7.10...v0.8.0-alpha1) (2018-04-03)



## [0.7.8](https://github.com/nextcloud/mail/compare/v0.7.7...v0.7.8) (2018-01-15)



## [0.7.4](https://github.com/nextcloud/mail/compare/v0.7.3...v0.7.4) (2017-10-30)



## [0.7.2](https://github.com/nextcloud/mail/compare/v0.7.1...v0.7.2) (2017-09-06)



# [0.2.0](https://github.com/nextcloud/mail/compare/v0.1.3...v0.2.0) (2015-08-28)



# [0.1.0](https://github.com/nextcloud/mail/compare/3098050b22d5ae619cf27772981fcc2a5e7960d0...v0.1.0) (2015-05-11)


### Reverts

* Revert "getStatus()->utf8/utf7imap does not always return with INBOX prefix, let's clean it up for good" ([203ddf5](https://github.com/nextcloud/mail/commit/203ddf5e8da689a2bfdffa8700c13bf444998d14))
* Revert "Remove wrapping div from backbone view for folders list" ([3098050](https://github.com/nextcloud/mail/commit/3098050b22d5ae619cf27772981fcc2a5e7960d0))



