<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\QueuedTracking\tests\Integration;

use Piwik\Common;
use Piwik\Db;
use Piwik\Plugins\CorePluginsAdmin\SettingsMetadata;
use Piwik\Plugins\QueuedTracking\API;
use Piwik\Plugins\QueuedTracking\Queue\Factory;
use Piwik\Plugins\QueuedTracking\SystemSettings;
use Piwik\Plugins\QueuedTracking\tests\Framework\TestCase\IntegrationTestCase;
use Piwik\Tests\Framework\Mock\FakeAccess;

/**
 * @group QueuedTracking
 * @group APITest
 * @group Plugins
 */
class APITest extends IntegrationTestCase
{
    public function test_testConnection_shouldSucceed_IfTheQueueCanBeUsed()
    {
        $message = $this->testConnection(array('redisHost' => '127.0.0.1', 'redisPort' => '6379', 'redisPassword' => ''));

        $this->assertStringContainsString('ConnectionTestSuccess', $message);
    }

    public function test_testConnection_shouldTestRedis_IfMysqlIsStillTheSavedBackend()
    {
        Factory::getSettings()->backend->setValue('mysql');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Connection to Redis failed');

        $this->testConnection(array('redisPort' => '6370'));
    }

    public function test_testConnection_shouldFail_IfServerIsWrong()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Connection to Redis failed');

        $this->testConnection(array('redisHost' => '127.0.0.1', 'redisPort' => '6370', 'redisPassword' => ''));
    }

    public function test_testConnection_shouldNotSaveAnything()
    {
        $this->testConnection(array('redisKeyPrefix' => 'notSaved:'));

        $this->assertSettingIsNotStored('redisKeyPrefix');
    }

    public function test_testConnection_shouldIgnoreOtherSettings()
    {
        $this->testConnection(array('queueEnabled' => '1', 'numQueueWorkers' => '9'));

        $this->assertFalse(Factory::getSettings()->queueEnabled->getValue());
        $this->assertNotSame(9, Factory::getSettings()->numQueueWorkers->getValue());
    }

    /**
     * @dataProvider getUnchangedPasswords
     */
    public function test_testConnection_shouldNotSendTheStoredPasswordToAnotherServer($values)
    {
        Factory::getSettings()->redisPassword->setValue('stored');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('ConnectionTestPasswordNeeded');

        $this->testConnection(array('redisHost' => '127.0.0.2') + $values);
    }

    public function getUnchangedPasswords()
    {
        return array(
            'placeholder of the form' => array(array('redisPassword' => SettingsMetadata::PASSWORD_PLACEHOLDER)),
            'password not sent' => array(array()),
        );
    }

    public function test_testConnection_shouldFail_IfUserIsNotSuperUser()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasSuperUserAccess');

        FakeAccess::clearAccess($superUser = false, $idSitesAdmin = array(1));

        $this->testConnection(array());
    }

    public function test_connectionTestField_shouldNeverBeStored()
    {
        $settings = new SystemSettings();
        $settings->redisConnectionTest->setValue('anything');
        $settings->save();

        $this->assertSettingIsNotStored('redisConnectionTest');
    }

    private function assertSettingIsNotStored($name)
    {
        $sql = 'SELECT COUNT(*) FROM ' . Common::prefixTable('plugin_setting') . ' WHERE plugin_name = ? AND setting_name = ?';

        $this->assertEquals(0, Db::fetchOne($sql, array('QueuedTracking', $name)));
    }

    private function testConnection($values)
    {
        $settings = array();
        foreach ($values as $name => $value) {
            $settings[] = array('name' => $name, 'value' => $value);
        }

        return API::getInstance()->testConnection(array('QueuedTracking' => $settings));
    }

    public function provideContainerConfig()
    {
        return array('Piwik\Access' => new FakeAccess());
    }
}
