<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 *
 */

namespace Piwik\Plugins\QueuedTracking;

use Piwik\Common;
use Piwik\Plugins\QueuedTracking\Queue\Backend\Redis;
use Piwik\Plugins\QueuedTracking\Queue\Lock;

class SystemCheck
{
    public function checkRedisIsInstalled()
    {
        if (!class_exists('\Redis', false) || !extension_loaded('redis')) {
            throw new \Exception('The phpredis extension is needed. Please check out https://github.com/nicolasff/phpredis');
        }
    }

    public function checkConnectionDetails(Redis $backend)
    {
        if (!$backend->testConnection()) {
            throw new \Exception('Connection to Redis failed. Please verify Redis host and port, as well as username and password if the server requires them');
        }

        $version = $backend->getServerVersion();

        // empty if the Redis user may not read it, such restrictions only exist since Redis 6
        if ($version !== '' && version_compare($version, '2.8.0') < 0) {
            throw new \Exception('At least Redis server 2.8.0 is required');
        }

        $this->checkQueueCanBeUsed($backend);
    }

    /**
     * A Redis user can be allowed to log in but not to use the keys or commands of the queue. Tracking requests would then
     * be lost, so we notice it before the queue is enabled.
     */
    private function checkQueueCanBeUsed(Redis $backend)
    {
        $id = 'SystemCheck' . Common::getRandomString(16);
        $listKey = Queue::PREFIX . $id;
        $lockKey = Lock::LOCK_KEY_START . $id;

        try {
            $backend->appendValuesToList($listKey, array('1'));
            $canUseList = $backend->getNumValuesInList($listKey) === 1
                && $backend->getFirstXValuesFromList($listKey, 1) === array('1');
            $backend->removeFirstXValuesFromList($listKey, 1);

            $canUseLock = $backend->setIfNotExists($lockKey, $id, 5)
                && $backend->expireIfKeyHasValue($lockKey, $id, 5)
                && $backend->deleteIfKeyHasValue($lockKey, $id);
        } catch (\Exception $e) {
            throw new \Exception('Connection to Redis works, but the queue cannot be used: ' . $e->getMessage());
        }

        if (!$canUseList || !$canUseLock) {
            throw new \Exception('Connection to Redis works, but the queue cannot be used: ' . $backend->getLastError());
        }
    }
}
