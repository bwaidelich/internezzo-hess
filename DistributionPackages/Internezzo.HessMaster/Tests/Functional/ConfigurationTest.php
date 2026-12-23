<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Tests\Functional;

use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Utility\Files;
use Symfony\Component\Yaml\Yaml;

class ConfigurationTest extends FunctionalTestCase
{
    /**
     * @test
     */
    public function languagesAreConfiguredWithoutFallbacks(): void
    {
        $presets = Yaml::parseFile(FLOW_PATH_ROOT . 'DistributionPackages/Internezzo.HessMaster/Configuration/Settings.yaml')['Neos']['ContentRepository']['contentDimensions']['language']['presets'];

        self::assertSame(['de', 'fr', 'it'], array_keys($presets));
        foreach ($presets as $language => $preset) {
            self::assertSame([$language], $preset['values']);
        }
    }

    /**
     * @test
     * @dataProvider packageKeys
     */
    public function backendLabelsAreAvailableInGermanAndEnglish(string $packageKey): void
    {
        $path = FLOW_PATH_ROOT . 'DistributionPackages/' . $packageKey . '/Resources/Private/Translations/';
        $german = $this->labels($path . 'de/', 'target');

        self::assertNotEmpty($german);
        self::assertNotContains('', $german);
        self::assertSame(array_keys($this->labels($path . 'en/', 'source')), array_keys($german));
    }

    /**
     * @return array<string, array{string}>
     */
    public function packageKeys(): array
    {
        return ['master' => ['Internezzo.HessMaster'], 'template' => ['Internezzo.HessNutzfahrzeuge'], 'bus' => ['Internezzo.HessBus']];
    }

    /**
     * @return array<string, string>
     */
    private function labels(string $path, string $element): array
    {
        $labels = [];
        foreach (Files::readDirectoryRecursively($path, '.xlf') as $file) {
            foreach (simplexml_load_string((string)file_get_contents($file))->file->body->children() as $unit) {
                $labels[substr($file, strlen($path)) . ':' . $unit['id']] = (string)$unit->{$element};
            }
        }
        ksort($labels);
        return $labels;
    }
}
