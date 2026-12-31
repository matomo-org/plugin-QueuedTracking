<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 *
 */

namespace Piwik\Plugins\QueuedTracking;

use Piwik\Piwik;
use Piwik\Plugins\CorePluginsAdmin\SettingsMetadata;
use Piwik\Plugins\QueuedTracking\Queue\Factory;

/**
 * API for plugin QueuedTracking. It is only used by the plugin settings page.
 *
 * @method static \Piwik\Plugins\QueuedTracking\API getInstance()
 */
class API extends \Piwik\Plugin\API
{
    private const TEST_TIMEOUT_IN_SECONDS = 5.0;

    /**
     * Tests whether the queue can be used with the given Redis settings. Nothing is saved.
     *
     * @internal
     * @param array $settingValues Format: array('QueuedTracking' => array(array('name' => 'redisHost', 'value' => '127.0.0.1')))
     * @return string A message if the queue can be used, an exception is thrown otherwise.
     */
    public function testConnection(
        #[\SensitiveParameter]
        $settingValues = array()
    ) {
        Piwik::checkUserHasSuperUserAccess();

        $settings = Factory::getSettings();
        $oldServer = $this->getServer($settings);

        $values = array_filter($settingValues['QueuedTracking'] ?? array(), function ($setting) {
            return in_array($setting['name'] ?? '', SystemSettings::REDIS_CONNECTION_SETTINGS, true);
        });

        // only changes the values for this request as we do not save them
        (new SettingsMetadata())->setPluginSettings(
            array('QueuedTracking' => $settings),
            array('QueuedTracking' => $values)
        );

        $isNewPassword = false;
        foreach ($values as $setting) {
            if ($setting['name'] === 'redisPassword' && $setting['value'] !== SettingsMetadata::PASSWORD_PLACEHOLDER) {
                $isNewPassword = true;
            }
        }

        // Saving settings requires a password confirmation but testing them does not, so the stored password must not be
        // sent to another server.
        if (!$isNewPassword && $settings->redisPassword->getValue() && $this->getServer($settings) !== $oldServer) {
            throw new \Exception(Piwik::translate('QueuedTracking_ConnectionTestPasswordNeeded'));
        }

        if (!$settings->redisTimeout->getValue()) {
            $settings->redisTimeout->setIsWritableByCurrentUser(true);
            $settings->redisTimeout->setValue(self::TEST_TIMEOUT_IN_SECONDS);
        }

        $settings->checkMatchHostsAndPorts();

        $systemCheck = new SystemCheck();
        if (!$settings->isUsingSentinelBackend()) {
            $systemCheck->checkRedisIsInstalled();
        }

        $backend = Factory::makeRedisBackendFromSettings($settings);
        $systemCheck->checkConnectionDetails($backend);

        return Piwik::translate(
            'QueuedTracking_ConnectionTestSuccess',
            $backend->getServerVersion() ?: Piwik::translate('General_Unknown')
        );
    }

    private function getServer(SystemSettings $settings): array
    {
        return array($settings->getRedisType(), $settings->redisHost->getValue(), $settings->redisPort->getValue());
    }
}
