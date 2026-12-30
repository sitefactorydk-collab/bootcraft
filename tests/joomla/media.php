<?php

/**
 * Tests images, videos and their files: saving, what visitors get, and who may open the media manager.
 *
 * install-cycle.sh runs this after pages.php, which has made the user "manager". By hand, on a test site only:
 * php tests/joomla/media.php <site directory> <site address> <administrator password>
 *
 * @package    SFPageBuilder
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

require __DIR__ . '/site.php';

/**
 * What the editor gets about the files of the website.
 *
 * @return array<string, mixed>
 */
function mediaOf(string $html): array
{
    preg_match('~<script type="application/json" class="joomla-script-options new">(.*?)</script>~s', $html, $match);

    return json_decode($match[1] ?? '', true)['com_sfpagebuilder.editor']['media'] ?? [];
}

[$directory, $address, $password] = site($argv);

$admin   = new Browser($address);
$visitor = new Browser($address);
$admin->logIn('admin', $password);

echo "Media\n";
$file  = 'images/joomla_black.png';
$image = static fn (string $src): string => page(element('i1', 'image', ['image' => ['src' => $src], 'alt' => 'Logo']));
save($admin, 0, ['title' => 'Page with media', 'published' => 1, 'content' => $image($file)]);
$id   = newest();
$view = "index.php?option=com_sfpagebuilder&view=page&id=$id";
openEditor($admin, $id);

$answer = saveContent($admin, $id, $image($file));
check('an image is saved', $answer['success'] && has(column($id, 'content'), $file), json_encode($answer));
$path = rtrim((string) parse_url($address, PHP_URL_PATH), '/') . "/$file";
$html = $visitor->get($view);
check('visitors get its address from the top of the website', has($html, " src=\"$path\""), $html);
$visitor->get($file);
check('and the file is there', $visitor->status === 200);
check('with the style sheet of the element', has($html, 'media/com_sfpagebuilder/css/image.css'));
check('but not those of others', !has($html, 'gallery.css') && !has($html, 'video.js'));

foreach (['javascript:alert(1)', 'images/a.jpg" onerror="alert(1)', 'data:image/svg+xml,x'] as $attack) {
    $answer = saveContent($admin, $id, $image($attack));
    check("refused: $attack", $admin->status === 422
        && ($answer['data']['problems'][0]['path'] ?? '') === '/root/0/children/0/props/image');
}

$video  = static fn (array $props): string => page(element('v1', 'video', $props));
$answer = saveContent($admin, $id, $video(['file' => ['src' => 'https://example.com/a.mp4']]));
check('a video file of another website is refused', $admin->status === 422);
$answer = saveContent($admin, $id, $video(['source' => 'external', 'embed' => 'youtube:M7lc1UVf-VE']));
$html   = $visitor->get($view);
check('a video on YouTube is saved', $answer['success'], json_encode($answer));
check('it is not loaded before the visitor agrees', has($html, 'data-video="youtube:M7lc1UVf-VE"', 'js/video.js')
    && preg_match('~(?:<iframe|src=)[^>]*youtu~', $html) === 0);

echo "Media manager\n";
$media = mediaOf(openEditor($admin, $id));
check('the editor knows where the website is', $media['root'] === rtrim($address, '/') . '/', json_encode($media));
check('Super Users can open the media manager', has((string) $media['managerUrl'], 'com_media', 'tmpl=component'));
closePage($admin, $id);

$rules = value("SELECT rules FROM #__assets WHERE name = 'com_media'");
$group = (int) value(
    "SELECT group_id FROM #__user_usergroup_map JOIN #__users ON id = user_id WHERE username = 'manager'"
);
setRules('com_sfpagebuilder', ['core.manage' => [$group => 1], 'core.edit' => [$group => 1]]);
setRules('com_media', ['core.manage' => [$group => 0]]);
$manager = new Browser($address);
$manager->logIn('manager', $password);
$media = mediaOf(openEditor($manager, $id));
check('others are not offered it', array_key_exists('managerUrl', $media) && $media['managerUrl'] === null);
$answer = saveContent($manager, $id, $image($file));
check('but can use an address', $answer['success'], json_encode($answer));
closePage($manager, $id);

sql("UPDATE #__assets SET rules = ? WHERE name = 'com_media'", [$rules]);
setRules('com_sfpagebuilder', []);
sql('DELETE FROM ' . TABLE . ' WHERE id = ?', [$id]);
check('', true);
