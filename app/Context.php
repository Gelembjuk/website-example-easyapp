<?php

namespace App;

use \Gelembjuk\EasyApp\Present\HTMLPresenter as HTMLPresenter;
use \Monolog\Logger as Logger;
use \Monolog\Handler\StreamHandler;
use \Monolog\Formatter\LineFormatter;

/**
 * One per request: the settings, the session, the loggers and the signed-in person.
 * Logs: storage/logs/log.txt (everything) and storage/logs/error.txt (errors only).
 */
class Context extends \Gelembjuk\EasyApp\Context {
    /**
     * @var \App\Config
     */
    public \Gelembjuk\EasyApp\Config $config;

    protected \Psr\Log\LoggerInterface $logger;
    public \Psr\Log\LoggerInterface $errorLogger;

    public LinksManager $linksManager;

    public string $tempFilesPath;
    public string $webPublicPath;
    public string $logDirectory;

    private ?array $user = null;
    private bool $userLoaded = false;

    protected function completeSettingsSetup()
    {
        $this->logDirectory = $this->applicationRootDirectory . '/storage/logs/';
        $this->tempFilesPath = $this->applicationRootDirectory . '/storage/tmp/';
        // The folder the domain shows. Normally public/; when the hosting can only show public_html,
        // deploy/public_html/index.php sits there and names itself (see docs/DEPLOY.md, layout B).
        $this->webPublicPath = defined('SITE_PUBLIC_DIR') ? rtrim(SITE_PUBLIC_DIR, '/\\') . '/' : $this->applicationRootDirectory . '/public/';
        foreach ([$this->logDirectory, $this->tempFilesPath, $this->applicationRootDirectory . '/storage/template_compile/'] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }

        $formatter = new LineFormatter("[%datetime%] %channel%.%level_name%: %message% %context% %extra%\n", "Y-m-d H:i:s");

        $this->logger = new Logger('default');
        $handler = new StreamHandler($this->logDirectory . 'log.txt');
        $handler->setFormatter($formatter);
        $this->logger->pushHandler($handler);

        $this->errorLogger = new Logger('error');
        $handler = new StreamHandler($this->logDirectory . 'error.txt');
        $handler->setFormatter($formatter);
        $this->errorLogger->pushHandler($handler);

        $this->linksManager = new LinksManager($this);
        HTMLPresenter\LinkPlugin::$linkManObject = $this->linksManager;

        // Every {$value} in a template is HTML-escaped; {$value nofilter} is the way out,
        // only for HTML the site made itself (rendered Markdown, JSON-LD).
        HTMLPresenter::$extraPluginsRegisterCallback = function ($smarty) {
            $smarty->setEscapeHtml(true);
        };
    }
    public function getLogger($channel): \Psr\Log\LoggerInterface
    {
        return $this->logger;
    }
    public function getAbsoluteBaseURL(): string
    {
        return $this->config->baseURL;
    }
    public function getPresenterSettings($format): array
    {
        if ($format == HTMLPresenter::OUTPUT_FORMAT) {
            return [
                'templatepath' => $this->applicationRootDirectory . '/resources/views/',
                'compiledpath' => $this->applicationRootDirectory . '/storage/template_compile/',
                'support_base_template' => 'true',
                'base_template_content_variable' => 'INNERCONTENTS',
                'enable_plugins' => ['jsonencode'],
                'extension' => 'htm',
            ];
        }
        return [];
    }
    /** The signed-in person's row (users), or null. A blocked account counts as signed out. */
    public function user(): ?array
    {
        if (!$this->userLoaded) {
            $this->userLoaded = true;
            $id = (int) $this->session->getUserID();
            $this->user = $id > 0 ? \App\Database\Users::getInstance($this)->get($id) : null;
            if ($this->user && $this->user['blocked'] === 'y') {
                $this->user = null;
            }
        }
        return $this->user;
    }
    public function forgetUser(): void
    {
        $this->userLoaded = false;
        $this->user = null;
    }
    public function isSignedIn(): bool
    {
        return $this->user() !== null;
    }
    public function isAdmin(): bool
    {
        return ($this->user()['is_admin'] ?? 'n') === 'y';
    }
    public function inDebugMode(): bool
    {
        return (bool) $this->config->debug;
    }
    public function rootDir(): string
    {
        return rtrim($this->applicationRootDirectory, '/') . '/';
    }
}
