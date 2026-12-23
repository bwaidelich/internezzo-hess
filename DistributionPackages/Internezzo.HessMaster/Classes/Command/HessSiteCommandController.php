<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Command;

use Internezzo\HessMaster\Service\SitePackageCloner;
use Internezzo\HessMaster\Service\SiteProvisioner;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Cli\CommandController;

/**
 * Commands to set up websites based on the common template (see Documentation/NeueSiteAufsetzen.md)
 */
class HessSiteCommandController extends CommandController
{
    /**
     * @Flow\Inject
     * @var SitePackageCloner
     */
    protected $sitePackageCloner;

    /**
     * @Flow\Inject
     * @var SiteProvisioner
     */
    protected $siteProvisioner;

    /**
     * Create a new site package from the template (HESS Nutzfahrzeuge)
     *
     * @param string $packageKey Package key of the new site, e.g. "Internezzo.HessBus"
     */
    public function cloneCommand(string $packageKey): void
    {
        try {
            $path = $this->sitePackageCloner->clone($packageKey);
        } catch (\InvalidArgumentException $exception) {
            $this->outputLine('<error>%s</error>', [$exception->getMessage()]);
            $this->quit(1);
        }
        $this->outputLine('<success>Created %s</success>', [$path]);
        $this->outputLine('Next steps:');
        $this->outputLine('  composer require "%s:@dev"', [strtolower(str_replace('.', '/', $packageKey))]);
        $this->outputLine('  ./flow hesssite:setup --package-key %s --name "..." --hostname "..."', [$packageKey]);
    }

    /**
     * Create the site, domain and basic page structure of a site package
     *
     * Only missing parts are created, so the command can be repeated, e.g. to add a language to an existing site.
     *
     * @param string $packageKey Package key of the site, e.g. "Internezzo.HessBus"
     * @param string $name Name of the site, e.g. "Hess Bus"
     * @param string $hostname Domain of the site without scheme, e.g. "www.hess-bus.ch"
     * @param string $languages Comma separated languages of the site
     * @param string $scheme Scheme of the domain
     */
    public function setupCommand(string $packageKey, string $name, string $hostname, string $languages = 'de,fr,it', string $scheme = 'https'): void
    {
        try {
            $messages = $this->siteProvisioner->provision($packageKey, $name, $hostname, $scheme, array_values(array_filter(array_map('trim', explode(',', $languages)))));
        } catch (\InvalidArgumentException $exception) {
            $this->outputLine('<error>%s</error>', [$exception->getMessage()]);
            $this->quit(1);
        }
        foreach ($messages as $message) {
            $this->outputLine('Created: %s', [$message]);
        }
        $this->outputLine('<success>%s</success>', [$messages === [] ? 'Nothing to do, the site is complete' : 'Done']);
    }
}
