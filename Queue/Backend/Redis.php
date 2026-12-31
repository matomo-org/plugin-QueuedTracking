<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 *
 */

namespace Piwik\Plugins\QueuedTracking\Queue\Backend;

use Piwik\Log;
use Piwik\Plugins\QueuedTracking\Queue\Backend;

class Redis implements Backend
{
    /**
     * @var \Redis|null
     */
    protected $redis;
    protected $host;
    protected $port;
    protected $timeout;
    protected $password;

    /**
     * @var string
     */
    private $username = '';

    /**
     * @var string
     */
    private $keyPrefix = '';

    /**
     * @var int|null
     */
    protected $database;

    /**
     * @var bool
     */
    protected $persistent = false;

    public function testConnection()
    {
        try {
            $this->connectIfNeeded();
            return 'TEST' === $this->redis->echo('TEST');
        } catch (\Exception $e) {
            Log::debug($e->getMessage());
        }

        return false;
    }

    public function getServerVersion()
    {
        $this->connectIfNeeded();

        $server = $this->getInfoIfPermitted(function () {
            return $this->redis->info('server');
        });

        if (empty($server)) {
            return '';
        }

        $version = $server['redis_version'];

        return $version;
    }

    public function getLastError()
    {
        $this->connectIfNeeded();

        return $this->redis->getLastError();
    }

    public function getMemoryStats()
    {
        $this->connectIfNeeded();

        return $this->getInfoIfPermitted(function () {
            return $this->redis->info('memory');
        });
    }

    /**
     * INFO is not needed to queue requests, and Redis users with restricted permissions are often not allowed to run it.
     */
    private function getInfoIfPermitted(callable $getInfo): array
    {
        try {
            return $getInfo() ?: [];
        } catch (\Exception $e) {
            if (strpos($e->getMessage(), 'NOPERM') !== 0) {
                throw $e;
            }
        }

        return [];
    }

    /**
     * Returns the time to live of a key that can expire in ms.
     * @param $key
     * @return int
     */
    public function getTimeToLive($key)
    {
        $this->connectIfNeeded();

        $ttl = $this->redis->pttl($key);

        if ($ttl == -1) {
            // key exists but has no associated expire
            return 99999999;
        }

        if ($ttl == -2) {
            // key does not exist
            return 0;
        }

        return $ttl;
    }

    public function appendValuesToList($key, $values)
    {
        $this->connectIfNeeded();

        foreach ($values as $value) {
            $this->redis->rPush($key, gzcompress($value));
        }

        // usually we would simply do call_user_func_array(array($redis, 'rPush'), $values); as rpush supports multiple values
        // at once but it seems to be not implemented yet see https://github.com/nicolasff/phpredis/issues/366
        // doing it in one command should be much faster as it requires less tcp communication. Anyway, we currently do
        // not write multiple values at once ... so it is ok!
    }

    public function getFirstXValuesFromList($key, $numValues)
    {
        if ($numValues <= 0) {
            return array();
        }

        $this->connectIfNeeded();
        $values = $this->redis->lRange($key, 0, $numValues - 1);
        foreach ($values as $key => $value) {
            $tmpValue = @gzuncompress($value); // Avoid warning if not compressed

            // if empty, string is not compressed. Use original value
            if (empty($tmpValue)) {
                $values[$key] = $value;
            } else {
                $values[$key] = $tmpValue;
            }
        }

        return $values;
    }

    public function removeFirstXValuesFromList($key, $numValues)
    {
        if ($numValues <= 0) {
            return;
        }

        $this->connectIfNeeded();
        $this->redis->ltrim($key, $numValues, -1);
    }

    public function hasAtLeastXRequestsQueued($key, $numValuesRequired)
    {
        if ($numValuesRequired <= 0) {
            return true;
        }

        $numActual = $this->getNumValuesInList($key);

        return $numActual >= $numValuesRequired;
    }

    public function getNumValuesInList($key)
    {
        $this->connectIfNeeded();

        return $this->redis->lLen($key);
    }

    public function setIfNotExists($key, $value, $ttlInSeconds)
    {
        $this->connectIfNeeded();
        $wasSet = $this->redis->set($key, $value, array('nx', 'ex' => $ttlInSeconds));

        return $wasSet;
    }

    /**
     * @internal for tests only
     * @return \Redis
     */
    public function getConnection()
    {
        return $this->redis;
    }

    /**
     */
    public function delete($key)
    {
        $this->connectIfNeeded();

        return $this->redis->del($key) > 0;
    }

    public function deleteIfKeyHasValue($key, $value)
    {
        if (empty($value)) {
            return false;
        }

        $this->connectIfNeeded();

        // see http://redis.io/topics/distlock
        $script = 'if redis.call("GET",KEYS[1]) == ARGV[1] then
    return redis.call("DEL",KEYS[1])
else
    return 0
end';

        // ideally we would use evalSha to reduce bandwidth!
        return (bool) $this->evalScript($script, array($key), array($value));
    }

    protected function evalScript($script, $keys, $args)
    {
        return $this->redis->eval($script, array_merge($keys, $args), count($keys));
    }

    public function getKeysMatchingPattern($pattern)
    {
        $this->connectIfNeeded();

        return $this->removeKeyPrefix($this->redis->keys($pattern) ?: []);
    }

    /**
     * phpredis adds the prefix to the pattern but does not remove it from the keys it returns.
     */
    private function removeKeyPrefix(array $keys): array
    {
        $length = strlen($this->keyPrefix);

        return array_map(function ($key) use ($length) {
            return substr($key, $length);
        }, $keys);
    }

    public function expireIfKeyHasValue($key, $value, $ttlInSeconds)
    {
        if (empty($value)) {
            return false;
        }

        $this->connectIfNeeded();

        $script = 'if redis.call("GET",KEYS[1]) == ARGV[1] then
    return redis.call("EXPIRE",KEYS[1], ARGV[2])
else
    return 0
end';
        // ideally we would use evalSha to reduce bandwidth!
        return (bool) $this->evalScript($script, array($key), array($value, (int) $ttlInSeconds));
    }

    public function get($key)
    {
        $this->connectIfNeeded();

        return $this->redis->get($key);
    }

    /**
     * @internal
     */
    public function flushAll()
    {
        $this->connectIfNeeded();
        $this->redis->flushDB();
    }

    private function connectIfNeeded()
    {
        if (!$this->isConnected()) {
            $this->connect();
        }
    }

    protected function connect()
    {
        $this->redis = new \Redis();

        if ($this->persistent) {
            // One persistent connection per database: a phpredis client sharing it could select() another database.
            $persistentId = 'queuedtracking-' . (int) $this->database;
            $success = $this->redis->pconnect($this->host, $this->port, $this->timeout, $persistentId, 100);
        } else {
            $success = $this->redis->connect($this->host, $this->port, $this->timeout, null, 100);
        }

        $credentials = $this->getCredentials();
        if ($success && !empty($credentials)) {
            $success = $this->redis->auth($credentials);
        }

        if ($this->keyPrefix !== '') {
            $this->redis->setOption(\Redis::OPT_PREFIX, $this->keyPrefix);
        }

        if (!empty($this->database) || 0 === $this->database) {
            $this->redis->select($this->database);
        }

        return $success;
    }

    public function setConfig(
        $host,
        $port,
        $timeout,
        #[\SensitiveParameter]
        $password
    ) {
        $this->disconnect();

        $this->host = $host;
        $this->port = $port;
        $this->timeout = $timeout;

        if (!empty($password)) {
            $this->password = $password;
        }
    }

    private function disconnect()
    {
        if ($this->isConnected()) {
            $this->redis->close();
        }

        $this->redis = null;
    }

    private function isConnected()
    {
        return isset($this->redis);
    }

    public function setDatabase($database)
    {
        $this->database = $database;
    }

    public function setUsername($username)
    {
        $this->username = (string) $username;
    }

    public function setKeyPrefix($keyPrefix)
    {
        $this->keyPrefix = (string) $keyPrefix;
    }

    /**
     * Without a username only the password is sent, which logs in the default user and also works before Redis 6. An ACL
     * user is always sent with a password, even an empty one, as the user may not need any.
     *
     * @return array|string|null
     */
    private function getCredentials()
    {
        if ($this->username === '') {
            return $this->password;
        }

        return [$this->username, (string) $this->password];
    }

    public function setUsePersistentConnection($persistent)
    {
        $this->persistent = (bool) $persistent;
    }
}
