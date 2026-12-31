<?php

/* Reminder: always indent with 4 spaces (no tabs). */
// +---------------------------------------------------------------------------+
// | Geeklog 2.2                                                               |
// +---------------------------------------------------------------------------+
// | functions.php                                                             |
// |                                                                           |
// | Functions implementing the theme API                                      |
// +---------------------------------------------------------------------------+
// | Copyright (C) 2000-2019 by the following authors:                         |
// |                                                                           |
// | Authors: Tony Bibbs        - tony AT tonybibbs DOT com                    |
// |          Mark Limburg      - mlimburg AT users DOT sourceforge DOT net    |
// |          Jason Whittenburg - jwhitten AT securitygeeks DOT com            |
// |          Dirk Haun         - dirk AT haun-online DOT de                   |
// |          Vincent Furia     - vinny01 AT users DOT sourceforge DOT net     |
// |          Rouslan Placella  - rouslan AT placella DOT com                  |
// +---------------------------------------------------------------------------+
// |                                                                           |
// | This program is free software; you can redistribute it and/or             |
// | modify it under the terms of the GNU General Public License               |
// | as published by the Free Software Foundation; either version 2            |
// | of the License, or (at your option) any later version.                    |
// |                                                                           |
// | This program is distributed in the hope that it will be useful,           |
// | but WITHOUT ANY WARRANTY; without even the implied warranty of            |
// | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the             |
// | GNU General Public License for more details.                              |
// |                                                                           |
// | You should have received a copy of the GNU General Public License         |
// | along with this program; if not, write to the Free Software Foundation,   |
// | Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, USA.           |
// |                                                                           |
// +---------------------------------------------------------------------------+

// this file can't be used on its own
if (strpos(strtolower($_SERVER['PHP_SELF']), 'functions.php') !== false) {
    die('This file can not be used on its own!');
}

/**
 * Return the configuration values for the theme
 */
function theme_config_denim_three()
{
    $options = array(
        'uikit_theme' => 'default',
        'use_minified_css'  => 1,   // 1:use  or 0:no_use minified css
        'block_left_search' => 1,   // 1:show or 0:hide left block searchbox
        'welcome_msg'       => 1,   // 1:show or 0:hide welcome message
        'trademark_msg'     => 0,   // 1:show or 0:hide trademark message on footer
        'execution_time'    => 0,   // 1:show or 0:hide execution time on footer
        'pagenavi_string'   => 1,   // 1:show or 0:hide text string of page navigation
        'header_brand_type' => 1,   // 1:text or 0:image type of header brand (site name)
        'off_canvas_mode'   => 2,   // 0:push 1:slide 2:reveal or 3:none mode of UIkit off-canvas animation
        'enable_etag'       => 0,   // 1:enable or 0:disable ETag (deprecated since version 2.2.0. keep the value to 0)
    );

    // All options below only required if specified
    // Some Options are used to display information about the theme on Geeklog and some plugins
    // Note: You can include a preview image for your theme in the root of your theme folder. The image must be the same name as your theme's folder and be either a .png or .jpg file type.
    return array(
        'theme_name'            => 'Denim Three', // Required
        'theme_version'         => '1.0.4', // Required - This theme version released Geeklog v2.2.2
        'theme_gl_version'      => '2.2.2', // Required - Minimum Geeklog version theme is compatible with
        'theme_description'     => '', // Can contain HTML
        'theme_author'          => 'dengen',
        'theme_author_url'      => 'https://www.geeklog.net/users.php?mode=profile&uid=13649',
        'theme_homepage'        => 'https://www.geeklog.net/',
        'theme_download_url'    => '',
        'theme_copyright'       => '2012-2022',
        'theme_license'         => 'GPL-2.0+', 
        'theme_path_site_logo'  => '/images/happa-game-logo.png', // Keep structured data and the configured site logo aligned with the branded header.
        'image_type'            => 'png',
        'doctype'               => 'xhtml5',
        'etag'                  => false, // never set this true. instead use $options['enable_etag'] above.
        'theme_plugins'         => '', // EXPERIMENTAL - Not required - Is used by all plugins - You can specify a COMPATIBLE theme (not a child theme) to use templates stored with some plugins. Can have problems if plugins include css and js files via their own functions.php
        'options'               => $options // Not required, some options of this theme
    );
}

/**
 * Build consistent SEO, Open Graph and language-alternate markup for Happa's
 * public landing pages. Article pages keep Geeklog's native canonical and
 * hreflang handling and use happa_buildOpenGraphHeader() below.
 */
function happa_buildSeoHeader($title, $description, $canonical, $image, $type, $jaUrl, $enUrl)
{
    $escape = static function ($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    };

    $locale = COM_getLanguageId() === 'ja' ? 'ja_JP' : 'en_US';
    $alternateLocale = $locale === 'ja_JP' ? 'en_US' : 'ja_JP';
    $header = '<meta name="description" content="' . $escape($description) . '">' . LB;
    $header .= '<link rel="canonical" href="' . $escape($canonical) . '">' . LB;
    $header .= '<link rel="alternate" hreflang="ja" href="' . $escape($jaUrl) . '">' . LB;
    $header .= '<link rel="alternate" hreflang="en" href="' . $escape($enUrl) . '">' . LB;
    $header .= '<link rel="alternate" hreflang="x-default" href="' . $escape($jaUrl) . '">' . LB;
    $header .= happa_buildOpenGraphHeader($title, $description, $canonical, $image, $type, $locale, $alternateLocale);

    return $header;
}

/**
 * Canonical link of an article list (2026-12-31). Each page of a topic list is its own canonical;
 * page 1 is the address without "page". $topicUrl is the address of the topic (TOPIC_getUrl).
 */
function happa_listCanonical($topicUrl, $page)
{
    $url = (string) $topicUrl;
    if ((int) $page > 1) {
        $url .= (strpos($url, '?') === false ? '?' : '&') . 'page=' . (int) $page;
    }
    return '<link rel="canonical" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8', false) . '">' . LB;
}

/**
 * Geeklog puts <link rel="canonical" href="(site)/"> on the front page itself, and the top page adds
 * the one of its language (/?lang=ja). Google ignores the canonical of a page that has two different
 * ones, so Geeklog's is taken out (2026-12-31). A page with only Geeklog's canonical is not changed.
 */
function happa_removeCoreHomeCanonical($html, $siteUrl)
{
    $any = '#<link\s+rel="canonical"\s+href="[^"]*"\s*/?>#i';
    if (preg_match_all($any, $html) < 2) {
        return $html;
    }
    $core = '#<link\s+rel="canonical"\s+href="' . preg_quote(rtrim($siteUrl, '/') . '/', '#') . '"\s*/?>\R?#i';
    $result = preg_replace($core, '', $html, 1);
    return $result === null ? $html : $result;
}

/**
 * Share-card image of an article (2026-11-22): the article's first image
 * (images/articles/<sid>_1.<ext>, written by the article inbox) so that X and
 * link previews show the article's own screenshot. Falls back to $fallback when
 * the article has no usable first image. Returns array(url, width, height).
 */
function happa_articleShareImage($sid, $fallback, $imagesPath, $imagesUrl)
{
    $result = array($fallback, 1200, 630);
    if (!is_string($sid) || !preg_match('/^[A-Za-z0-9_.\-]{1,128}$/', $sid)) {
        return $result;
    }
    foreach (array('jpg', 'jpeg', 'png', 'gif', 'webp') as $extension) {
        $name = $sid . '_1.' . $extension;
        $file = rtrim($imagesPath, '/\\') . DIRECTORY_SEPARATOR . 'articles' . DIRECTORY_SEPARATOR . $name;
        if (!is_file($file)) {
            continue;
        }
        $size = @getimagesize($file);
        // X needs at least 300x157 for a large summary card.
        if (is_array($size) && $size[0] >= 300 && $size[1] >= 157) {
            $result = array(rtrim($imagesUrl, '/') . '/articles/' . rawurlencode($name), (int) $size[0], (int) $size[1]);
        }
        break;
    }
    return $result;
}

/**
 * Search title of a blog article (2026-11-30). Titles start with "DEVELOPMENT PLAN #n —" or
 * "DEVELOPMENT SNAPSHOT #n —", which pushed the subject to the end of the <title> and left the
 * game name out. The <title> puts the subject first and the game name and number after it. The
 * heading on the page does not change. A page title set on its own in Geeklog is kept.
 */
function happa_articleSearchTitle($title, $pageTitle, $sid)
{
    $title = (string) $title;
    if ($pageTitle !== '' && $pageTitle !== $title) {
        return $pageTitle;
    }
    if (!preg_match('/^DEVELOPMENT (PLAN|SNAPSHOT) #(\d+)\s*[\x{2014}\-]+\s*(.+)$/u', $title, $match)) {
        return $title;
    }
    $english = substr((string) $sid, -3) === '_en';
    if ($english) {
        return $match[3] . ' | Ashwind Chronicle ' . ($match[1] === 'PLAN' ? 'Dev Plan' : 'Devlog') . ' #' . $match[2];
    }
    return $match[3] . '｜Ashwind Chronicle ' . ($match[1] === 'PLAN' ? '開発構想' : '開発記録') . ' #' . $match[2];
}

/**
 * Search description of a blog article (2026-11-30): the article's own opening text. Development
 * plans begin with the same notice ("this is a plan, not implemented yet"), which made every plan
 * show the same snippet; the notice, image tags and image captions (paragraphs that are only <em>)
 * are left out. A description set in Geeklog is used as it is.
 */
function happa_articleSearchDescription($metaDescription, $introHtml, $sid)
{
    $metaDescription = trim((string) $metaDescription);
    if ($metaDescription !== '') {
        return $metaDescription;
    }
    $english = substr((string) $sid, -3) === '_en';
    $html = preg_replace('/\[(?:image|unscaled)\d+(?:_left|_right)?\]/i', ' ', (string) $introHtml);
    $parts = array();
    if (preg_match_all('#<p\b[^>]*>(.*?)</p>#is', $html, $paragraphs)) {
        foreach ($paragraphs[1] as $paragraph) {
            if (preg_match('#^\s*<em\b[^>]*>.*</em>\s*$#is', $paragraph)) {
                continue;
            }
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($paragraph), ENT_QUOTES, 'UTF-8')));
            if ($text === '' || strpos($text, 'これから開発したい内容を紹介する構想の記事です') !== false
                || stripos($text, 'This is a development plan') === 0) {
                continue;
            }
            $parts[] = $text;
        }
    }
    if (count($parts) === 0) {
        $parts[] = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
    }
    $text = implode(' ', $parts);
    $limit = $english ? 155 : 110;
    if (mb_strlen($text, 'UTF-8') > $limit) {
        $text = rtrim(mb_substr($text, 0, $limit - 1, 'UTF-8')) . '…';
    }
    return $text;
}

/** JSON-LD script element for structured data (2026-11-30). */
function happa_jsonLd(array $data)
{
    return '<script type="application/ld+json">'
        . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
        . '</script>' . LB;
}

/** BlogPosting structured data of a blog article (2026-11-30). */
function happa_articleJsonLd($headline, $description, $url, $image, $published, $modified, $author, $sid)
{
    global $_CONF;

    $data = array(
        '@context' => 'https://schema.org',
        '@type' => 'BlogPosting',
        'headline' => mb_substr(html_entity_decode((string) $headline, ENT_QUOTES, 'UTF-8'), 0, 110, 'UTF-8'),
        'description' => (string) $description,
        'url' => (string) $url,
        'mainEntityOfPage' => (string) $url,
        'image' => array((string) $image),
        'datePublished' => date('c', (int) $published),
        'inLanguage' => substr((string) $sid, -3) === '_en' ? 'en' : 'ja',
        'author' => array('@type' => 'Person', 'name' => (string) $author, 'url' => $_CONF['site_url'] . '/'),
        'publisher' => array(
            '@type' => 'Organization',
            'name' => 'Happa',
            'url' => $_CONF['site_url'] . '/',
            'logo' => array('@type' => 'ImageObject', 'url' => $_CONF['site_url'] . '/images/happa-game-logo.png'),
        ),
        'about' => array('@type' => 'VideoGame', 'name' => 'Ashwind Chronicle', 'url' => $_CONF['site_url'] . '/'),
    );
    if ((int) $modified > (int) $published) {
        $data['dateModified'] = date('c', (int) $modified);
    }
    return happa_jsonLd($data);
}

/** VideoGame structured data of the top page (2026-11-30). The game is distributed free of charge. */
function happa_gameJsonLd($name, $description, $url, $image, $language)
{
    global $_CONF;

    return happa_jsonLd(array(
        '@context' => 'https://schema.org',
        '@type' => 'VideoGame',
        'name' => (string) $name,
        'alternateName' => array('Ashwind Chronicle', 'アッシュウィンド・クロニクル', '灰と風の年代記'),
        'description' => (string) $description,
        'url' => (string) $url,
        'image' => (string) $image,
        'genre' => $language === 'ja' ? array('ストラテジー', 'シミュレーション') : array('Strategy', 'Simulation'),
        'gamePlatform' => 'PC',
        'operatingSystem' => 'Windows',
        'applicationCategory' => 'Game',
        'inLanguage' => array('ja', 'en'),
        'isAccessibleForFree' => true,
        'author' => array('@type' => 'Organization', 'name' => 'Happa', 'url' => $_CONF['site_url'] . '/'),
        'sameAs' => array($_CONF['site_url'] . '/downloads/index.php'),
    ));
}

function happa_buildOpenGraphHeader($title, $description, $canonical, $image, $type = 'website', $locale = '', $alternateLocale = '', $imageWidth = 1200, $imageHeight = 630)
{
    $escape = static function ($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    };

    if ($locale === '') {
        $locale = COM_getLanguageId() === 'ja' ? 'ja_JP' : 'en_US';
    }
    if ($alternateLocale === '') {
        $alternateLocale = $locale === 'ja_JP' ? 'en_US' : 'ja_JP';
    }

    $header = '<meta property="og:type" content="' . $escape($type) . '">' . LB;
    $header .= '<meta property="og:site_name" content="Happa">' . LB;
    $header .= '<meta property="og:title" content="' . $escape($title) . '">' . LB;
    $header .= '<meta property="og:description" content="' . $escape($description) . '">' . LB;
    $header .= '<meta property="og:url" content="' . $escape($canonical) . '">' . LB;
    $header .= '<meta property="og:image" content="' . $escape($image) . '">' . LB;
    $header .= '<meta property="og:image:width" content="' . (int) $imageWidth . '">' . LB;
    $header .= '<meta property="og:image:height" content="' . (int) $imageHeight . '">' . LB;
    $header .= '<meta property="og:locale" content="' . $escape($locale) . '">' . LB;
    $header .= '<meta property="og:locale:alternate" content="' . $escape($alternateLocale) . '">' . LB;
    $header .= '<meta name="twitter:card" content="summary_large_image">' . LB;
    $header .= '<meta name="twitter:title" content="' . $escape($title) . '">' . LB;
    $header .= '<meta name="twitter:description" content="' . $escape($description) . '">' . LB;
    $header .= '<meta name="twitter:image" content="' . $escape($image) . '">' . LB;

    return $header;
}

/**
 * Return an array of CSS files to be loaded
 */
function theme_css_denim_three()
{
    global $_CONF, $LANG_DIRECTION;

    $theme_var = theme_config_denim_three();

    $direction = ($LANG_DIRECTION === 'rtl') ? '-rtl' : '';
    $ui_theme = '';
    if (in_array($theme_var['options']['uikit_theme'], array('gradient', 'almost-flat'))) {
        $ui_theme = '.' . $theme_var['options']['uikit_theme'];
    }
    $min = ($theme_var['options']['use_minified_css'] === 1) ? '.min' : '';

    // array of css packages
    $css_packages = array();

    // main package items
    $css_items = array();

    // add uikit css
    $css_items[] = array(
        'name'       => 'uikit3',
        'file'       => '/vendor/uikit3/css/uikit' . $direction . $min . '.css',
        'attributes' => array('media' => 'all'),
        'priority'   => 80
    );

    // add main css of this theme
    $css_items[] = array(
        'name'       => 'main', // don't use the name 'theme' to control the priority
        'file'       => '/layout/' . $_CONF['theme'] . '/css_' . $LANG_DIRECTION . '/style' . $ui_theme . $min . '.css',
        'attributes' => array('media' => 'all'),
        'priority'   => 90
    );

    // add additional css of this theme
    $css_items[] = array(
        'name'       => 'additional',
        'file'       => '/layout/' . $_CONF['theme'] . '/css_' . $LANG_DIRECTION . '/additional.css',
        'attributes' => array('media' => 'all'),
        'priority'   => 91
    );

    // add custom css of this theme
    $css_items[] = array(
        'name'       => 'custom',
        'file'       => '/layout/' . $_CONF['theme'] . '/css_' . $LANG_DIRECTION . '/custom.css',
        'attributes' => array('media' => 'all'),
        'priority'   => 91
    );

    $css_items[] = array(
        'name'       => 'happa-brand-20260815-v22',
        'file'       => '/layout/' . $_CONF['theme'] . '/css_' . $LANG_DIRECTION . '/happa-brand-20260815-v22.css',
        'attributes' => array('media' => 'all'),
        'priority'   => 92
    );

    // MyShop supporter wall is also rendered on the site homepage.
    $css_items[] = array(
        'name'       => 'myshop-support-20260815-v1',
        'file'       => '/myshop/style.css',
        'attributes' => array('media' => 'all'),
        'priority'   => 93
    );

    // register main css package
    $css_packages[] = array(
        'name'      => 'main_package',
        'css_items' => $css_items,
    );

    // never packed css items
    $never_packed_items = array();

    $result = array();
    $result = $never_packed_items;
    if ($theme_var['options']['enable_etag'] === 1) {
        foreach($css_packages as $package) {
            $result[] = array(
                'name'      => $package['name'],
                'file'      => '/layout/' . $_CONF['theme'] . '/css/style.css.php?theme='
                                    . $_CONF['theme'] . '&amp;package=' . $package['name'] . '&amp;dir=' . $LANG_DIRECTION,
                'css_items' => $package['css_items'],
                'priority'  => 90
            );
        }
    } else {
        foreach($css_packages as $package) {
            $result = array_merge($result, $package['css_items']);
        }
    }

    return $result;
}

/**
 * Return an array of JS libraries to be loaded
 */
function theme_js_libs_denim_three()
{
    $theme_var = theme_config_denim_three();

    $result = array();
    $result[] = array(
        'library' => 'jquery',
        'footer'  => false // Required, default = true
    );

    $result[] = array(
        'library' => 'uikit3',
        'footer'  => false, // Required, default = true
    );

    $result[] = array(
        'library' => 'uikit3_modifier',
        'footer'  => false, // Required, default = true
    );

    return $result;
}

/**
 * Return an array of JS files to be loaded
 */
function theme_js_files_denim_three()
{
    global $_CONF;

    $result = array();

    $result[] = array(
        'name'     => 'theme.script',
        'file'     => '/layout/' . $_CONF['theme'] . '/javascript/script.js',
        'footer'   => true, // Not required, default = true
        'priority' => 100 // Not required, default = 100
    );

    return $result;
}

/**
 * Return an array of javascript code to be loaded
 */
function theme_js_denim_three()
{
    global $_CONF;

    $result = array();

    // For Cookie consent v3.1.1 customizations
    // Add EU Cookie Consent - https://www.osano.com/cookieconsent
    // Customizations - https://www.osano.com/cookieconsent/documentation/javascript-api/
    if (isset($_CONF['cookie_consent']) && $_CONF['cookie_consent']) {
        $_CONF['cookie_consent_theme_customization'] = true; // Let's Geeklog know their are customizations

        $cookie_consent_href = '';
        if (isset($_CONF['about_cookies_link']) && !empty($_CONF['about_cookies_link'])) {
            $cookie_consent_href = '"href": "' . $_CONF['about_cookies_link'] . '",';
        }

        $result[] = array(
            'code'     => '
                            window.cookieconsent.initialise({
                                "palette": {
                                    "popup": {
                                        "background": "#000"
                                    },
                                    "button": {
                                        "background": "#f1d600"
                                    }
                                },
                                "content": {
                                    "message": "This website uses cookies to ensure you get the best experience on our website.",
                                    "dismiss": "Got it!",
                                    ' . $cookie_consent_href . '
                                    "link": "Learn more"
                                }
                            });
                        ',
            'wrap'     => true, // Not required, wrap code <script> and </script> tags
            'footer'   => true, // Not required, default = true
        );
    }

    return $result;
}

/**
 * Do any other initialisation here
 */
function theme_init_denim_three()
{
    global $_BLOCK_TEMPLATE, $_CONF;

    /*
     * For left/right block support there is no longer any need for the theme to
     * put code into functions.php to set specific templates for the left/right
     * versions of blocks. Instead, Geeklog will automagically look for
     * blocktemplate-left.thtml and blocktemplate-right.thtml if given
     * blocktemplate.thtml from $_BLOCK_TEMPLATE. So, if you want different left
     * and right templates from admin_block, just create blockheader-list-left.thtml
     * etc.
     */

    $_BLOCK_TEMPLATE['_msg_block'] = 'blockheader-message.thtml,blockfooter-message.thtml';
    $_BLOCK_TEMPLATE['configmanager_block'] = 'blockheader-config.thtml,blockfooter-config.thtml';
    $_BLOCK_TEMPLATE['configmanager_subblock'] = 'blockheader-config.thtml,blockfooter-config.thtml';
    $_BLOCK_TEMPLATE['whats_related_block'] = 'blockheader-related.thtml,blockfooter-related.thtml';
    $_BLOCK_TEMPLATE['articles_related_block'] = 'blockheader-related.thtml,blockfooter-related.thtml';
    $_BLOCK_TEMPLATE['story_options_block'] = 'blockheader-related.thtml,blockfooter-related.thtml';

	// Block used to display admin lists (including simple)
	$_BLOCK_TEMPLATE['_admin_list'] = 'blockheader-child.thtml,blockfooter.thtml';

    // Define the blocks that are a list of links styled as an unordered list - using class="blocklist"
    $_BLOCK_TEMPLATE['admin_block'] = 'blockheader-list.thtml,blockfooter-list.thtml';
    $_BLOCK_TEMPLATE['section_block'] = 'blockheader-list.thtml,blockfooter-list.thtml';

    if (!COM_isAnonUser()) {
        $_BLOCK_TEMPLATE['user_block'] = 'blockheader-list.thtml,blockfooter-list.thtml';
    }
	
	// Available Blocks not used currently by theme
	// $_BLOCK_TEMPLATE['_admin_block'] // Main Block for Page used by Admin
	// $_BLOCK_TEMPLATE['_staticpages_block'] // Main Block to wrap Static Page
	// $_BLOCK_TEMPLATE['older_stories_block'] // Block to wrap Older Stories Block
	// $_BLOCK_TEMPLATE['whats_new_block'] // Block to wrap What's New Block	
}

/**
* Return information for the request item location
* CSS Classes, Styles, etc... can be passed
 */
function theme_getThemeItem_denim_three($item)
{
    $retval = '';

    switch ($item) {
        case 'core-file-print-css': // Return Common CSS file to be used for print pages - New item as of GL v2.2.1sr1
            global  $_CONF, $LANG_DIRECTION;
            $dir = isset($LANG_DIRECTION) && ($LANG_DIRECTION === 'rtl') ? 'rtl' : 'ltr';
            $retval = 'layout/' . $_CONF['theme'] . '/css_' . $dir . '/print.css';
            break;

        // ***************************
        // Item names used for lists created by COM_makeList
        // These original list items css classes which were defined way back in Geeklog 1.3. Most are not in use anymore by any updated theme
        // 'list-new-plugins', 'list-story-options', 'list-older-stories', 'list-feed', 'list-new-comments', 'list-new-trackbacks', 'list-whats-related', 'list-new-links', 'list-personal-events', 'list-site-events'

        // New Core, Article, Topic, Comment locations added Geeklog 2.2.1
        // Theme can pass a specific infor if needed else return empty string. Plugins can also set their own item locations and define their css classes in the plugin templates functions.php file
        // ***************************
        case 'article-css-list-options':  // Return 1 or more CSS Classes - replacing "list-story-options"
            $retval = 'list-story-options'; // used by denim, denim_curve, modern_curve
            break;

        case 'comment-css-user-avatar': // Return 1 or more CSS Classes - Add to user generated photo for comments - New item as of GL v2.2.1
            $retval = 'uk-comment-avatar';
            break;

        case 'comment-width-user-avatar': // Return width in pixels of user photos in comments - New item as of GL v2.2.1
            $retval = '80';
            break;

        // If Generate User Icon Automatically (config option generate_user_icon) is true  use the setting below to change the look
        // Geeklog generates a URL with letters and color settings like this: https://ui-avatars.com/api/?name=ME&color=000000&background=B4ED88&size=128
        // This option will add extra settings to the end of this URL.
        // Please visit https://ui-avatars.com/ for the full list of options you can change (which include, bold, font-size and rounded)
        case 'core-auto-generated-user-avatar-settings':
            //$retval = '&rounded=true';
            break;

        case 'core-css-list-default': // Return 1 or more CSS Classes -  Default List styling - not used yet
        case 'core-css-list-new': // Return 1 or more CSS Classes - For What's New Block - replacing "list-new-plugins", 'list-new-comments', 'list-new-trackbacks'
        case 'core-css-list-feed': // Return 1 or more CSS Classes - For RSS Feed Portal Block - replacing "list-feed"
        case 'article-css-list-directory':  // Return 1 or more CSS Classes - For Article Directory page - New item as of GL v2.2.1
        case 'article-css-list-related': // Return 1 or more CSS Classes - For Article Page What's Related List - replacing 'list-whats-related'
        case 'article-css-list-related-articles': // Return 1 or more CSS Classes - For Article Page You might also like - New item as of GL v2.2.1sr1
        case 'article-css-list-older':  // Return 1 or more CSS Classes - For Older Articles Block - replacing "list-older-stories"
        case 'topic-css-list-related': // Return 1 or more CSS Classes - For Autotags Related Topic items list - New item as of GL v2.2.1

        // If any other items requested return empty string
        default:
           break;
    }

    return $retval;
}

/**
 * Return an array of Block Locations for a theme (besides left and right)
 */
/*
EXAMPLE CODE ONLY. Follow instructions below to implement.

The code below can be added to the footer.html where you want the blocks to appear
{!if blocks_footer}
{blocks_footer}
{!endif}

Then uncomment this function below to register the above block location with Geeklog. Any new or updated blocks can then be assigned the following block location in the Block Editor

function theme_getBlockLocations_denim_three()
{
    $block_locations = array();

    // Add any extra block positions in theme. Locations can have one or more variables assigned to them
    // Remember these locations can only appear in templates that PLG_templateSetVars is used with
    $block_locations[] = array(
        'id'                => 'denim_three_footer', // Unique string. No other block location (includes Geeklog itself and any other plugins or themes) can share the same id ("left" and "right" are already taken).
        'name'              => 'Denim Three Footer', // (should use language variable here)
        'description'       => 'Blocks will appear at the bottom of all pages.', // (should use language variable here)
        'template_name'     => 'footer',
        'template_variable' => 'blocks_footer'
    );

    return $block_locations;
}
*/
