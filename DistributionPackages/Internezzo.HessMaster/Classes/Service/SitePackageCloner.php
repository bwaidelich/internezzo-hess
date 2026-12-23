<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Service;

use Neos\Flow\Annotations as Flow;
use Neos\Utility\Files;

/**
 * Creates a new site package from the template package (the website "HESS Nutzfahrzeuge")
 *
 * All occurrences of the package name are replaced in file contents. The content export (Resources/Private/Content)
 * is not copied, because it belongs to the template site.
 *
 * @Flow\Scope("singleton")
 */
class SitePackageCloner
{
    private const VENDOR = 'Internezzo';
    private const IGNORED_PATH = '/Resources/Private/Content/';

    /**
     * @Flow\InjectConfiguration(package="Internezzo.HessMaster", path="siteTemplate.packageKey")
     * @var string
     */
    protected $templatePackageKey;

    /**
     * Directory that contains the site packages
     *
     * @var string
     */
    protected $packagesPath = FLOW_PATH_ROOT . 'DistributionPackages';

    /**
     * @return string path of the new package
     * @throws \InvalidArgumentException if the package key is invalid or already in use
     */
    public function clone(string $packageKey): string
    {
        if (preg_match('/^' . self::VENDOR . '\.[A-Z][A-Za-z0-9]+$/', $packageKey) !== 1) {
            throw new \InvalidArgumentException(sprintf('The package key "%s" is invalid, expected something like "%s.HessBus"', $packageKey, self::VENDOR), 1766490001);
        }
        $templatePath = $this->packagePath($this->templatePackageKey);
        $targetPath = $this->packagePath($packageKey);
        if (!is_dir($templatePath)) {
            throw new \InvalidArgumentException(sprintf('The template package "%s" does not exist', $templatePath), 1766490002);
        }
        if (file_exists($targetPath)) {
            throw new \InvalidArgumentException(sprintf('The package "%s" already exists', $targetPath), 1766490003);
        }

        $templateName = substr($this->templatePackageKey, strlen(self::VENDOR) + 1);
        $name = substr($packageKey, strlen(self::VENDOR) + 1);
        $replacements = [
            $templateName => $name,
            strtolower($templateName) => strtolower($name),
        ];
        foreach (Files::readDirectoryRecursively($templatePath, null, false, true) as $templateFile) {
            $relativePath = substr(Files::getUnixStylePath($templateFile), strlen($templatePath));
            if (str_starts_with($relativePath, self::IGNORED_PATH)) {
                continue;
            }
            $targetFile = $targetPath . $relativePath;
            Files::createDirectoryRecursively(dirname($targetFile));
            $content = (string)file_get_contents($templateFile);
            // Leave binary files (images, fonts, ...) untouched
            $isText = preg_match('//u', $content) === 1 && !str_contains($content, "\0");
            file_put_contents($targetFile, $isText ? strtr($content, $replacements) : $content);
        }
        return $targetPath;
    }

    private function packagePath(string $packageKey): string
    {
        return Files::concatenatePaths([$this->packagesPath, $packageKey]);
    }
}
