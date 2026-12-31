<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\QueuedTracking\tests\Integration\Queue\Backend;

use Piwik\Plugins\QueuedTracking\Queue;
use Piwik\Plugins\QueuedTracking\Queue\Backend\Redis;
use Piwik\Plugins\QueuedTracking\Queue\Factory;
use Piwik\Plugins\QueuedTracking\SystemCheck;
use Piwik\Plugins\QueuedTracking\tests\Framework\TestCase\IntegrationTestCase;

/**
 * @group QueuedTracking
 * @group Redis
 * @group RedisTest
 * @group Queue
 * @group Tracker
 */
class RedisAclTest extends IntegrationTestCase
{
    private const USER_NO_PASSWORD = 'queuedTrackingTestNoPassword';
    private const USER_PASSWORD = 'queuedTrackingTestPassword';
    private const PREFIX = 'aclTest:';

    /**
     * @var \Redis
     */
    private $admin;

    public function setUp(): void
    {
        parent::setUp();

        $backend = $this->createRedisBackend();
        if (version_compare($backend->getServerVersion(), '6.0.0') < 0) {
            $this->markTestSkipped('ACL users require Redis 6');
        }

        $this->admin = $backend->getConnection();
        $this->clearBackend();

        // what a shared host typically allows: own keys only, neither INFO, KEYS nor CONFIG
        $rules = array('reset', 'on', '~' . self::PREFIX . '*', '+@all', '-@dangerous');
        $this->admin->rawCommand('ACL', 'SETUSER', self::USER_NO_PASSWORD, ...array_merge($rules, array('nopass')));
        $this->admin->rawCommand('ACL', 'SETUSER', self::USER_PASSWORD, ...array_merge($rules, array('>secret')));
    }

    public function tearDown(): void
    {
        if ($this->admin) {
            $this->admin->rawCommand('ACL', 'DELUSER', self::USER_NO_PASSWORD, self::USER_PASSWORD);
            $this->clearBackend();
        }

        parent::tearDown();
    }

    /**
     * @dataProvider getValidCredentials
     */
    public function test_connect_shouldLogInTheConfiguredUser($username, $password)
    {
        $backend = $this->makeBackend($username, $password, self::PREFIX);

        $this->assertTrue($backend->testConnection());
        $this->assertSame($username, $backend->getConnection()->rawCommand('ACL', 'WHOAMI'));
    }

    public function getValidCredentials()
    {
        return array(
            'user without password' => array(self::USER_NO_PASSWORD, ''),
            'user with password' => array(self::USER_PASSWORD, 'secret'),
        );
    }

    public function test_connect_shouldFail_IfPasswordIsWrong()
    {
        $this->assertFalse($this->makeBackend(self::USER_PASSWORD, 'wrong', self::PREFIX)->testConnection());
        $this->assertFalse($this->makeBackend(self::USER_PASSWORD, '', self::PREFIX)->testConnection());
    }

    public function test_connect_shouldLogInTheDefaultUser_IfNoUsernameIsConfigured()
    {
        $backend = $this->makeBackend('', '', '');

        $this->assertTrue($backend->testConnection());
        $this->assertSame('default', $backend->getConnection()->rawCommand('ACL', 'WHOAMI'));
    }

    public function test_keyPrefix_shouldBeAddedToAllKeys()
    {
        $backend = $this->makeBackend(self::USER_NO_PASSWORD, '', self::PREFIX);

        $backend->appendValuesToList('list', array('a', 'b'));
        $this->assertTrue($backend->setIfNotExists('lock', 'mine', 50));

        $keys = $this->admin->keys('*');
        sort($keys);
        $this->assertSame(array(self::PREFIX . 'list', self::PREFIX . 'lock'), $keys);

        $this->assertSame(array('a', 'b'), $backend->getFirstXValuesFromList('list', 5));
        $backend->removeFirstXValuesFromList('list', 1);
        $this->assertSame(1, $backend->getNumValuesInList('list'));

        $this->assertSame('mine', $backend->get('lock'));
        $this->assertFalse($backend->expireIfKeyHasValue('lock', 'other', 100));
        $this->assertTrue($backend->expireIfKeyHasValue('lock', 'mine', 100));
        $this->assertGreaterThan(50000, $backend->getTimeToLive('lock'));
        $this->assertTrue($backend->deleteIfKeyHasValue('lock', 'mine'));
        $this->assertTrue($backend->delete('list'));

        $this->assertSame(array(), $this->admin->keys('*'));
    }

    public function test_getKeysMatchingPattern_shouldOnlyFindOwnKeysAndReturnThemWithoutPrefix()
    {
        $this->admin->set('QueuedTrackingLock1', 'other installation');

        $backend = $this->makeBackend('', '', self::PREFIX);
        $backend->setIfNotExists('QueuedTrackingLock2', 'mine', 100);

        $keys = $backend->getKeysMatchingPattern('QueuedTrackingLock*');

        $this->assertSame(array('QueuedTrackingLock2'), $keys);
        $this->assertTrue($backend->delete($keys[0]));
    }

    public function test_getServerVersionAndMemoryStats_shouldBeEmpty_IfUserMayNotReadThem()
    {
        $backend = $this->makeBackend(self::USER_NO_PASSWORD, '', self::PREFIX);

        $this->assertSame('', $backend->getServerVersion());
        $this->assertSame(array(), $backend->getMemoryStats());
    }

    public function test_checkConnectionDetails_shouldNotFailAndNotLeaveKeysBehind_IfUserCanUseTheQueue()
    {
        $backend = $this->makeBackend(self::USER_NO_PASSWORD, '', self::PREFIX);

        (new SystemCheck())->checkConnectionDetails($backend);

        $this->assertSame(array(), $this->admin->keys('*'));
    }

    public function test_checkConnectionDetails_shouldFail_IfUserMayNotUseTheKeys()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Connection to Redis works, but the queue cannot be used: NOPERM');

        (new SystemCheck())->checkConnectionDetails($this->makeBackend(self::USER_NO_PASSWORD, '', 'otherPrefix:'));
    }

    public function test_checkConnectionDetails_shouldFail_IfUserMayNotRunTheLockScripts()
    {
        $this->admin->rawCommand('ACL', 'SETUSER', self::USER_NO_PASSWORD, '-@scripting');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Connection to Redis works, but the queue cannot be used: NOPERM');

        (new SystemCheck())->checkConnectionDetails($this->makeBackend(self::USER_NO_PASSWORD, '', self::PREFIX));
    }

    public function test_queue_shouldProcessRequestSets()
    {
        $backend = $this->makeBackend(self::USER_NO_PASSWORD, '', self::PREFIX);

        $manager = Factory::makeQueueManager($backend);
        $manager->setNumberOfAvailableQueues(1);
        $manager->setNumberOfRequestsToProcessAtSameTime(1);
        $manager->addRequestSetToQueues($this->buildRequestSet(1));

        $this->assertSame(1, $this->admin->lLen(self::PREFIX . Queue::PREFIX));

        $queue = $manager->lockNext();
        $this->assertInstanceOf(Queue::class, $queue);
        $this->assertCount(1, $queue->getRequestSetsToProcess());
        $queue->markRequestSetsAsProcessed();
        $manager->unlock();

        $this->assertSame(array(), $this->admin->keys('*'));
    }

    private function makeBackend($username, $password, $keyPrefix): Redis
    {
        $settings = Factory::getSettings();
        $settings->redisUsername->setValue($username);
        $settings->redisPassword->setValue($password);
        $settings->redisKeyPrefix->setValue($keyPrefix);

        try {
            return Factory::makeBackendFromSettings($settings);
        } finally {
            $settings->redisUsername->setValue('');
            $settings->redisPassword->setValue('');
            $settings->redisKeyPrefix->setValue('');
        }
    }
}
