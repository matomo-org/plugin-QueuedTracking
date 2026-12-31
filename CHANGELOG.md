## Changelog
6.0.11
- Added the settings `redisUsername` and `redisKeyPrefix` to use a standalone Redis or Valkey server with ACL users, for example on shared hosting
- Added a button to the plugin settings to test the Redis connection before saving
- Enabling the queue now fails with an error if the Redis user is not allowed to use the queue, instead of tracking requests being lost afterwards
- A user of a standalone Redis no longer needs permission to run `INFO` and `CONFIG`

6.0.10 - 2026-12-28
- Updated translations

6.0.9 - 2026-12-21
- Updated translations

6.0.8 - 2026-12-14
- Updated translations

6.0.7 - 2026-12-07
- Fixed the requests following one that a plugin rejects with a client error, such as a `BadRequestException`, in a queued request set being lost; the rejected request is now skipped on its own, like an invalid request, instead of being logged as a warning
- Fixed PHP 8.4 deprecation notices

6.0.6 - 2026-11-30
- Updated translations

6.0.5 - 2026-11-23
- Added the `redisPersistentConnection` setting to reuse one Redis connection per PHP process instead of connecting on every tracking request

6.0.4 - 2026-11-09
- Fixed a queue worker crashing and keeping its queue locked when a database deadlock was caught while tracking a request; the request set is now retried

6.0.3 - 2026-11-02
- Fixed existing QueuedTracking settings being cleared when the plugin is installed.
- Fixed database deadlocks, lock wait timeouts and snapshot isolation conflicts not being retried when Matomo uses the MYSQLI database adapter
- Fixed the requests following an invalid request in a queued bulk request being lost: a request rejected as invalid is now skipped on its own, as without the queue
- Fixed a valid request being lost, and a request for an unknown site being processed again, when a request set had to be retried after one of its requests failed

6.0.2 - 2026-10-20
- Fixed queue processing failing with a fatal error, and some hits being counted twice, after a database deadlock or a MariaDB snapshot isolation conflict; requests hit by a snapshot isolation conflict are now retried
- Fixed requests being lost when the retry after a database deadlock or snapshot isolation conflict failed because of a different request

6.0.1 - 2026-10-05
- Fixed the Redis cluster backend reporting a fatal error instead of the configuration problem when the configured hosts and ports do not match, or when the cluster cannot be reached

6.0.0 - 2026-08-09
- Compatibility with Matomo 6

5.2.0 - 2025-11-25
- No longer disable Provider plugin automatically. If performance issues occur, please disable it manually or install an ASN geolocation database (https://matomo.org/faq/how-to/setting-up-accurate-visitors-geolocation/).

5.1.3 - 2025-09-01
- Add support for Sentinel password
- Security hardening

5.1.2 - 2025-07-07
- Textual changes

5.1.1 - 2024-10-23
- Fixed fatal error when running queuedtracking:monitor command on Windows

5.1.0 - 2024-10-21
- Increased number of queue tracking workers to 4096
- Enhance queue monitor and process commands
- Added Redis cluster option 

5.0.7 - 2024-08-26
- Fixed old redis sentinel config issue

5.0.6
- Fixed unable to configure redis socket with port 0

5.0.5
- Improved plugin reliability
- Added system settings to list of text that can be translated

5.0.4
- Added plugin category for Marketplace

5.0.3
- Added code to skip maxmemory config check when --skip-max-memory-config-check=1

5.0.2
- Fix merge issue in previous release

5.0.1
- Compatibility with Matomo 5.0.0-b4

5.0.0
- Compatibility with Matomo 5.0
 
4.0.7
- Improved error handling for tracking requests

4.0.6
- Started using flushDB instead of flushAll for Redis

4.0.5
- Translation changes

4.0.4
- Clarify inline help for "Queue enabled" config setting

4.0.3
- Replace Redis::delete() with Redis::del() and fix a warning

4.0.2
- Support new option `--force-num-requests-process-at-once` to the process command

4.0.1
- Improve compatibility with PHP 7.4

4.0.0
- Compatibility with Matomo 4.0

3.3.5
- Improve update script to first add primary key and then remove index

3.3.4
- Use primary key instead of a unique index for mysql backend for better replication

3.3.3
- Add possibility to ignore queued tracking handler and track request directly into the database

3.3.2
- Send branded HTML email

3.3.1
- Support MySQLi adapter

3.3.0 
- When using 3rd party cookies, the 3rd party cookie value will not be overwritten by local site visitor id values
 
3.2.1
- Faster queue locking
- More debug output while processing

3.2.0
- Added possibility to use a MySQL backend instead of redis
- New option `queue-id` for the `queuedtracking:process` command which may improve processing speed as the command would only focus on one queue instead of trying to get the lock for a random queue.
- Various other minor performance improvements
- New feature: Get notified by email when a single queue reaches a specific threshold

3.0.2

- Ensure do not track cookie works

3.0.1

- Added possibility to define a unix socket instead of a host and path.

3.0.0

- Compatibility with Piwik 3.0

0.3.2

- Fixes a bug in the lock-status command where it may report a queue as locked while it was not

0.3.1

- Fixed Redis Sentinel was not working properly. Sentinel can be now configured via the UI and not via config. Also
  multiple servers can be configured now.

0.3.0

- Added support to use Redis Sentinel for automatic failover

0.2.6

- When a request takes more than 2 seconds and debug tracker mode is enabled, log information about the request.

0.2.5

- Use a better random number generator if available on the system to more evenly process queues.

0.2.4

- The command `queuedtracking:monitor` will now work even when the queue is disabled

0.2.3

- Added more tests and information to the `queuedtracking:test` command
- It is now possible to configure up to 16 workers

0.2.2

- Improved output for the new `test` command
- New FAQ entries

0.2.1

- Added a new command to test the connection to Redis. To test yor connection use `./console queuedtracking:test`

0.2.0

- Compatibility w/ Piwik 2.15.

0.1.6
 
- For bulk requests we do no longer skip all tracking requests after a tracking request that has an invalid `idSite` set. The same behaviour was changed in Piwik 2.14 for regular bulk requests.

0.1.5

- Fixed a notice in case an incompatible Redis version is used.

0.1.4

- It is now possible to start multiple workers for faster insertion from Redis to the database. This can be configured in the "Plugin Settings"
- Monitor does now output information whether a processor is currently processing the queue.
- Added a new command `queuedtracking:lock-status` that outputs the status of each queue lock. This command can also unlock a queue by using the option `--unlock`.
- Added a new command `queuedtracking:print-queued-requests` that outputs the next requests to process in each queue.
- If someone passes the option `-vvv` to `./console queuedtracking:process` the Tracker debug mode will be enabled and additional information will be printed to the screen.

0.1.2

- Updated description on Marketplace

0.1.0

- Initial Release
