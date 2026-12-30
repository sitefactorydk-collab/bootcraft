# Making an add-on for Joomla

An add-on is a normal Joomla plugin in the group `sfpagebuilder`. It brings one or more elements for SF Page Builder. An element needs no PHP: a JSON file describes its settings and its HTML.

Your element appears by itself in the editor, on the website, and for connected AI apps.

This guide builds a small add-on with opening hours. A complete, larger example is the FAQ in [`examples/joomla/plg_sfpagebuilder_examplefaq`](../examples/joomla/plg_sfpagebuilder_examplefaq). Everything that a JSON file can contain is in [element-definitions.md](element-definitions.md).

## 1. The files

Make a folder `plg_sfpagebuilder_hours` with these files. `hours` is the name of the plugin. Choose your own, with small letters and digits only.

The manifest tells Joomla what to install. Joomla takes the name of the plugin from `plugin="hours"`. The media folder must be called `plg_sfpagebuilder_` and the name of the plugin.

**`hours.xml`**

```xml
<?xml version="1.0" encoding="UTF-8"?>
<extension type="plugin" group="sfpagebuilder" method="upgrade">
    <name>Opening hours for SF Page Builder</name>
    <author>Example</author>
    <creationDate>2026-12</creationDate>
    <copyright>(C) 2026 Example</copyright>
    <license>GPL-2.0-or-later</license>
    <version>1.0.0</version>
    <description>An element with opening hours.</description>
    <files>
        <folder plugin="hours">elements</folder>
    </files>
    <media destination="plg_sfpagebuilder_hours" folder="media">
        <folder>css</folder>
        <folder>js</folder>
    </media>
</extension>
```

The element. Each JSON file in the folder `elements` is one. The part of `type` before the slash is your vendor name. It keeps your elements apart from those of others, so use the same one in all your add-ons. `custom` is not possible, because elements that are made on the website use it.

**`elements/hours.json`**

```json
{
    "type": "example/hours",
    "version": 1,
    "title": "Opening hours",
    "description": "Opening hours for each day, with today highlighted. Use it on contact pages.",
    "group": "content",
    "children": [],
    "groups": {
        "days": { "title": "Days" },
        "design": { "title": "Design" }
    },
    "assets": { "styles": ["hours.css"], "scripts": ["hours.js"] },
    "settings": {
        "heading": {
            "type": "text",
            "title": "Heading",
            "description": "Shown above the opening hours. Leave it empty for none.",
            "maxLength": 200,
            "default": "Opening hours"
        },
        "days": {
            "type": "list",
            "title": "Days",
            "description": "The days in the order in which they are shown.",
            "group": "days",
            "maxItems": 14,
            "item": {
                "title": "Day",
                "settings": {
                    "name": {
                        "type": "text",
                        "title": "Name",
                        "description": "What visitors read, for example Monday.",
                        "maxLength": 50,
                        "default": "Monday"
                    },
                    "weekday": {
                        "type": "choice",
                        "title": "Weekday",
                        "description": "The day of the week, so that today can be highlighted.",
                        "options": [
                            { "value": "Mo", "title": "Monday" },
                            { "value": "Tu", "title": "Tuesday" },
                            { "value": "We", "title": "Wednesday" },
                            { "value": "Th", "title": "Thursday" },
                            { "value": "Fr", "title": "Friday" },
                            { "value": "Sa", "title": "Saturday" },
                            { "value": "Su", "title": "Sunday" }
                        ],
                        "default": "Mo"
                    },
                    "hours": {
                        "type": "text",
                        "title": "Hours",
                        "description": "For example 09:00 - 17:00, or Closed.",
                        "maxLength": 50,
                        "default": "09:00 - 17:00"
                    }
                }
            },
            "default": [],
            "example": [
                { "name": "Monday", "weekday": "Mo", "hours": "09:00 - 17:00" },
                { "name": "Sunday", "weekday": "Su", "hours": "Closed" }
            ]
        },
        "highlight": {
            "type": "boolean",
            "title": "Highlight today",
            "description": "Shows the hours of today in a colour.",
            "group": "design",
            "default": true
        },
        "color": {
            "type": "color",
            "title": "Colour for today",
            "description": "The background of today. It needs enough contrast to the text.",
            "group": "design",
            "default": "#fff3cd",
            "if": { "setting": "highlight" }
        }
    },
    "template": {
        "tag": "div",
        "if": { "setting": "days" },
        "classes": ["example-hours"],
        "attributes": { "data-highlight": { "setting": "highlight", "map": { "true": "on", "false": "" } } },
        "variables": { "--example-hours-today": { "setting": "color" } },
        "content": [
            { "tag": "h3", "if": { "setting": "heading" }, "content": [{ "text": "heading" }] },
            {
                "tag": "dl",
                "content": [
                    {
                        "each": "days",
                        "content": [
                            {
                                "tag": "div",
                                "classes": ["example-hours-day"],
                                "attributes": { "data-weekday": { "setting": "weekday" } },
                                "content": [
                                    { "tag": "dt", "content": [{ "text": "name" }] },
                                    { "tag": "dd", "content": [{ "text": "hours" }] }
                                ]
                            }
                        ]
                    }
                ]
            }
        ]
    }
}
```

The style sheet. Start every class with your vendor name, so that it does not clash with others. The classes of Bootstrap 5.3 are available, too.

**`media/css/hours.css`**

```css
.example-hours-day {
    display: flex;
    justify-content: space-between;
    padding: 4px 8px;
}

.example-hours-day dd {
    margin: 0;
}

.example-hours-day.is-today {
    background: var(--example-hours-today, transparent);
}
```

The script. Joomla runs it when the page is complete. There can be several of your elements on one page.

**`media/js/hours.js`**

```js
(() => {
    const today = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'][new Date().getDay()];

    document
        .querySelectorAll(`.example-hours[data-highlight] [data-weekday="${today}"]`)
        .forEach((day) => day.classList.add('is-today'));
})();
```

## 2. Install and try it

1. Make a ZIP of the contents of the folder. `hours.xml` must be at the top level of the ZIP.
2. Install it under **System > Install > Extensions**.
3. Joomla installs plugins switched off. Enable it under **System > Manage > Plugins**.
4. Open **Components > SF Page Builder**. If something is wrong with your add-on, a message there says what and where.
5. Open a page in the editor. "Opening hours" is in the list of elements.

To change something, raise `<version>` in the manifest and install the new ZIP over the old one.

## 3. PHP, if the template is not enough

PHP can change the settings before the template uses them, and add to the finished HTML. Use it for data that is only known on the website, or for data for search engines. If you do not need it, skip this step.

This example adds the opening hours in the format of [schema.org](https://schema.org/openingHours). It needs three more files, and two more lines in the manifest: `namespace` and the folders.

**`hours.xml`**

```xml
<?xml version="1.0" encoding="UTF-8"?>
<extension type="plugin" group="sfpagebuilder" method="upgrade">
    <name>Opening hours for SF Page Builder</name>
    <author>Example</author>
    <creationDate>2026-12</creationDate>
    <copyright>(C) 2026 Example</copyright>
    <license>GPL-2.0-or-later</license>
    <version>1.1.0</version>
    <description>An element with opening hours.</description>
    <namespace path="src">Example\Plugin\SFPageBuilder\Hours</namespace>
    <files>
        <folder plugin="hours">elements</folder>
        <folder>services</folder>
        <folder>src</folder>
    </files>
    <media destination="plg_sfpagebuilder_hours" folder="media">
        <folder>css</folder>
        <folder>js</folder>
    </media>
</extension>
```

Joomla starts every modern plugin with a file like this.

**`services/provider.php`**

```php
<?php

defined('_JEXEC') or die;

use Example\Plugin\SFPageBuilder\Hours\Extension\Hours;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static fn (): PluginInterface => new Hours((array) PluginHelper::getPlugin('sfpagebuilder', 'hours'))
        );
    }
};
```

The plugin says which class belongs to which element. SF Page Builder only starts it when the element is shown.

**`src/Extension/Hours.php`**

```php
<?php

namespace Example\Plugin\SFPageBuilder\Hours\Extension;

use Example\Plugin\SFPageBuilder\Hours\Output\HoursOutput;
use Joomla\CMS\Plugin\CMSPlugin;
use Sitefactory\SFPageBuilder\Renderer\ElementOutput;
use Sitefactory\SFPageBuilder\Renderer\OutputProvider;

defined('_JEXEC') or die;

final class Hours extends CMSPlugin implements OutputProvider
{
    public function getOutput(string $type): ?ElementOutput
    {
        return $type === 'example/hours' ? new HoursOutput() : null;
    }
}
```

**`src/Output/HoursOutput.php`**

```php
<?php

namespace Example\Plugin\SFPageBuilder\Hours\Output;

use Joomla\CMS\Factory;
use Sitefactory\SFPageBuilder\Renderer\ElementContext;
use Sitefactory\SFPageBuilder\Renderer\ElementOutput;

defined('_JEXEC') or die;

final class HoursOutput extends ElementOutput
{
    public function finish(string $html, array $props, ElementContext $context): string
    {
        $hours = [];

        foreach ($props['days'] as $day) {
            if (preg_match('/^(\d\d:\d\d) - (\d\d:\d\d)$/D', $day['hours'], $times)) {
                $hours[] = "{$day['weekday']} $times[1]-$times[2]";
            }
        }

        if ($html === '' || $hours === []) {
            return $html;
        }

        $data = [
            '@context'     => 'https://schema.org',
            '@type'        => 'LocalBusiness',
            'name'         => Factory::getApplication()->get('sitename'),
            'openingHours' => $hours,
        ];

        // JSON_HEX_TAG, so that no text can end the script.
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);

        return "$html<script type=\"application/ld+json\">$json</script>";
    }
}
```

There are two methods, and you can use either or both:

| Method | What it does |
|---|---|
| `prepare($props, $context)` | Returns the settings with other values. The template still makes the HTML and escapes everything. |
| `finish($html, $props, $context)` | Returns the HTML that visitors get. **Nothing checks or escapes what you add here**, so use `htmlspecialchars()` for every text. |

`$context` helps with things that depend on the page:

| | |
|---|---|
| `$context->id` | The id of the element, unique on the page |
| `$context->uniqueId('dog')` | An id that no other add-on gets on this page: `dog`, then `dog-2` |
| `$context->richText($props['answer'])` | A formatted text as visitors get it, with readable addresses |
| `$context->url($props['link']['url'])` | An address as visitors get it, not escaped. Empty if it is not safe. |
| `$context->mediaUrl($props['photo']['src'])` | The address of an image or file as visitors get it, not escaped. Empty if it is not safe. |
| `$context->color($props['color'])` | A colour as CSS. It can be a global colour of the website, such as `global:brand`, which becomes a CSS variable. |

## Good to know

**The preview.** The editor shows what the template makes, with your style sheets. It runs neither your JavaScript nor your PHP. Make an element that is useful without them, and let them add to it.

**Spacing, colours and so on.** Every element has a "Style" tab with spacing, text, background, border, shadow and visibility, also yours. You do not have to do anything. The styles use classes on the tags of your template. If your PHP replaces the HTML instead of adding to it, keep them. See [Styles](element-definitions.md#styles).

**Where the PHP runs.** On the website, and also in the administration and for AI apps, to check pages and to preview them. Do not rely on a menu item or on the template of the website. Do not send emails or save anything while an element is shown.

**Changes to your element.** Raise its `version` when you change its settings, and add a migration that turns the old settings into the new ones. Otherwise, your element does not fit what is saved on existing pages, and visitors do not see it there. Nothing is lost: it returns when you correct it. See [Migrations](element-definitions.md#migrations). Changes to texts, the template and files need no new version of the element.

**Mistakes.** They do not stop the rest of the page or other add-ons:

| Mistake | What happens |
|---|---|
| A definition is wrong | The element is missing until it is corrected. Pages keep it, but visitors do not see it. |
| The settings have changed without a migration | The same, on pages where the old settings do not fit. |
| The PHP throws an exception or an error | Visitors get what the template makes, without what the PHP adds. |
| A CSS or JavaScript file is missing | The element is shown without it. |

Administrators see all of these in the page list. A mistake that only happens on one page is shown in the settings of that page. PHP cannot catch everything: too much memory, or two classes with the same name, still stop the page.

**Disabling and uninstalling.** Pages keep the content of your elements. Visitors do not see them until the add-on is enabled again. Leave the access level of the plugin at "Public", because Joomla hides plugins from everybody else.

**Languages.** The texts in the JSON file are English. Put translations into `language/da-DK/plg_sfpagebuilder_hours.ini`, and add `<folder>language</folder>` to the files in the manifest. The keys are described under [Translations](element-definitions.md#translations): here, `COM_SFPAGEBUILDER_ELEMENT_EXAMPLE_HOURS_TITLE`.

**Scripts of Bootstrap.** `"assets": { "bootstrap": ["collapse"] }` loads Joomla's own copy, on pages with your element only. Never bring a second copy: both would react to every click.

**Style sheets of the template.** The template of a website can replace your files, as with every Joomla extension: `media/templates/site/cassiopeia/css/plg_sfpagebuilder_hours/hours.css`.

**Accessibility.** Pages should meet WCAG 2.2 AA. Use a real `button` for everything that can be pressed, give every field a `label`, and test your element with the keyboard.

---

`tests/joomla/addons.php` builds this add-on from the text above and installs it, so the guide keeps working. The file names in bold and the code below them are what it reads.
