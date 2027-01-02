<?php

/**
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

namespace Sitefactory\Bootcraft\Site\Service;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\HelperFactoryInterface;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Finder\Site\Helper\RouteHelper;
use Joomla\Registry\Registry;
use Sitefactory\Bootcraft\Elements\TemplateChecker;
use Sitefactory\Bootcraft\Renderer\LanguageLink;
use Sitefactory\Bootcraft\Renderer\SiteForm;
use Sitefactory\Bootcraft\Renderer\VisitorTools;
use Throwable;

defined('_JEXEC') or die;

/**
 * Joomla's Smart Search, its login, and the languages of its language switcher.
 *
 * The editor is in the administration. There, everything is as a guest sees it, and the forms lead nowhere.
 */
final class SiteVisitorTools implements VisitorTools
{
    /** Joomla's own words, so that they are translated wherever Joomla is. */
    private const TEXTS = [
        'search'    => 'JSEARCH_FILTER_SUBMIT',
        'languages' => 'JFIELD_LANGUAGE_LABEL',
        'login'     => 'JLOGIN',
        'logout'    => 'JLOGOUT',
        'username'  => 'JGLOBAL_USERNAME',
        'password'  => 'JGLOBAL_PASSWORD',
        'remember'  => 'JGLOBAL_REMEMBER_ME',
        'reset'     => 'MOD_LOGIN_FORGOT_YOUR_PASSWORD',
        'remind'    => 'MOD_LOGIN_FORGOT_YOUR_USERNAME',
        'register'  => 'MOD_LOGIN_REGISTER',
    ];

    private const PAGES = [
        'loginPage' => 'login',
        'reset'     => 'reset',
        'remind'    => 'remind',
        'register'  => 'registration',
    ];

    private readonly bool $isOnSite;

    /** @var array<string, SiteForm|null> */
    private array $forms = [];

    /** @var list<LanguageLink>|null */
    private ?array $languages = null;

    private ?Language $texts = null;

    /**
     * @param   string  $language  Only for the editor: the language of what is edited, or "*".
     */
    public function __construct(private readonly CMSApplicationInterface $app, private readonly string $language = '*')
    {
        $this->isOnSite = $app->isClient('site');
    }

    public function form(string $name): ?SiteForm
    {
        if (!array_key_exists($name, $this->forms)) {
            $this->forms[$name] = match ($name) {
                'search' => $this->search(),
                'login'  => $this->isGuest() ? $this->account('user.login', [
                    'username' => 'username',
                    'password' => 'password',
                ] + (PluginHelper::isEnabled('system', 'remember') ? ['remember' => 'remember'] : [])) : null,
                'logout' => $this->isGuest() ? null : $this->account('user.logout', []),
            };
        }

        return $this->forms[$name];
    }

    public function languages(): array
    {
        if ($this->languages === null) {
            try {
                $languages = Multilanguage::isEnabled()
                    ? ($this->isOnSite ? $this->links() : $this->samples())
                    : [];
            } catch (Throwable $e) {
                // It asks the component of the page for its translations, which may be from anybody.
                Log::add("The languages cannot be shown: {$e->getMessage()}", Log::ERROR, 'com_bootcraft');
                $languages = [];
            }

            $this->languages = count($languages) > 1 ? $languages : [];
        }

        return $this->languages;
    }

    public function page(string $name): string
    {
        $isMissing = $name === 'register' && !ComponentHelper::getParams('com_users')->get('allowUserRegistration');

        return $this->isGuest() && !$isMissing
            ? Route::link('site', 'index.php?option=com_users&view=' . self::PAGES[$name], false)
            : '';
    }

    public function user(): string
    {
        return $this->isGuest() ? '' : (string) $this->app->getIdentity()->name;
    }

    public function text(string $name): string
    {
        if ($this->texts === null) {
            $this->texts = $this->isOnSite ? $this->app->getLanguage() : Factory::getContainer()
                ->get(LanguageFactoryInterface::class)->createLanguage($this->languageInEditor());

            if (!$this->isOnSite) {
                $this->texts->load('joomla', JPATH_SITE);
            }

            $this->texts->load('mod_login', JPATH_SITE);
        }

        return $this->texts->_(self::TEXTS[$name]);
    }

    /**
     * For the editor.
     *
     * @return  array<string, array<mixed>|object>
     */
    public function describe(): array
    {
        $names = array_keys(TemplateChecker::FORMS);
        $forms = array_filter(array_combine($names, array_map($this->form(...), $names)));

        return [
            'forms'     => array_map(static fn (SiteForm $form): array => $form->toArray(), $forms),
            'languages' => array_map(static fn (LanguageLink $one): array => $one->toArray(), $this->languages()),
            'pages'     => array_map($this->page(...), array_combine(TemplateChecker::PAGES, TemplateChecker::PAGES)),
            'texts'     => array_map($this->text(...), array_combine(TemplateChecker::TEXTS, TemplateChecker::TEXTS)),
        ];
    }

    private function isGuest(): bool
    {
        return !$this->isOnSite || ($this->app->getIdentity()?->guest ?? true);
    }

    /**
     * Smart Search. Its fields are in the address, so whatever the address has already must become a field, too.
     */
    private function search(): ?SiteForm
    {
        if (!ComponentHelper::isEnabled('com_finder')) {
            return null;
        }

        $fields = ['query' => 'q'];

        if (!$this->isOnSite) {
            return new SiteForm('', false, $fields);
        }

        $address = new Uri(Route::_(RouteHelper::getSearchRoute(), false));
        $hidden  = array_filter($address->getQuery(true), is_string(...));
        unset($hidden['q']);

        return new SiteForm($address->toString(['path']), false, $fields, $hidden);
    }

    /**
     * Logging in and out. Visitors stay on the page where they are.
     *
     * @param   array<string, string>  $fields
     */
    private function account(string $task, array $fields): SiteForm
    {
        if (!$this->isOnSite) {
            return new SiteForm('', true, $fields);
        }

        $document = $this->app->getDocument();

        if ($document instanceof HtmlDocument) {
            // Joomla does the same. Otherwise, the form stops working after a while.
            $document->getWebAssetManager()->useScript('keepalive');
        }

        return new SiteForm(Route::_('index.php', false), true, $fields, [
            'option'                => 'com_users',
            'task'                  => $task,
            'return'                => base64_encode(Uri::getInstance()->toString()),
            Session::getFormToken() => '1',
        ]);
    }

    /**
     * The same as in Joomla's language switcher, which also knows the translations of articles and of our own pages.
     *
     * @return  list<LanguageLink>
     */
    private function links(): array
    {
        $module = $this->app->bootModule('mod_languages', 'site');

        if (!$module instanceof HelperFactoryInterface) {
            return [];
        }

        $params = new Registry();

        return array_map(static fn (object $language): LanguageLink => new LanguageLink(
            (string) $language->title_native,
            strtoupper((string) $language->sef),
            (string) $language->lang_code,
            // Joomla has escaped it.
            html_entity_decode((string) $language->link, ENT_QUOTES | ENT_HTML5),
            (bool) $language->active,
            (bool) $language->rtl
        ), array_values($module->getHelper('LanguagesHelper')->getLanguages($params)));
    }

    /**
     * The same languages for the editor, where there is no page that could be translated.
     *
     * @return  list<LanguageLink>
     */
    private function samples(): array
    {
        $installed = LanguageHelper::getInstalledLanguages(0);
        $homes     = array_map(
            static fn (object $item): string => (string) $item->language,
            $this->app->getMenu('site')->getItems('home', '1')
        );
        $languages = array_filter(
            LanguageHelper::getLanguages(),
            static fn (object $language): bool => isset($installed[$language->lang_code])
                && in_array($language->lang_code, $homes, true)
        );

        return array_map(fn (object $language): LanguageLink => new LanguageLink(
            (string) $language->title_native,
            strtoupper((string) $language->sef),
            (string) $language->lang_code,
            '',
            $language->lang_code === $this->languageInEditor(),
            (bool) (LanguageHelper::getMetadata($language->lang_code)['rtl'] ?? false)
        ), array_values($languages));
    }

    private function languageInEditor(): string
    {
        return $this->language === '*'
            ? (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB')
            : $this->language;
    }
}
