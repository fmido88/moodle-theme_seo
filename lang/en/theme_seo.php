<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Language file.
 *
 * @package   theme_seo
 * @copyright 2025 Mo Farouk
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();
$string['cachedef_seo'] = 'Page info';
$string['choosereadme'] = 'Theme SEO used to enhance Search Engine Optimization for Moodle, it has no styles of its own so you must select a parent theme to use it.';
$string['configtitle'] = 'SEO';
$string['context'] = 'Context';
$string['contextid'] = 'Context id';
$string['contextinstanceid'] = 'Context instance id';
$string['contextname'] = 'Context name';
$string['density'] = 'Density';
$string['descriptionoverride'] = 'Override description';
$string['duplicateexternallinks'] = 'Duplicate external links';
$string['duplicateinternallinks'] = 'Duplicate internal links';
$string['externalLinks'] = 'Outbound links';
$string['externallinks'] = 'External links';
$string['goodpoints'] = 'Good points';
$string['guestpreviewpage'] = 'Preview page a guest';
$string['invalidschema'] = 'The markup schema is not valid JSON: {$a}';
$string['robotsnotwritten'] = 'robots.txt was not written: {$a}';
$string['sitemapnotwritten'] = 'The sitemap was not written: {$a}';
$string['sitemapwritten'] = 'Sitemap written with {$a->urls} urls in {$a->parts} part(s).';
$string['indexable'] = 'Indexable';
$string['linkstatus_broken'] = 'Broken';
$string['linkstatus_invalid'] = 'Malformed';
$string['linkstatus_login'] = 'Goes to login';
$string['linkstatus_missinganchor'] = 'Missing anchor';
$string['linkstatus_ok'] = 'OK';
$string['linkstatus_redirect'] = 'Redirects';
$string['linkstatus_skipped'] = 'Not a link';
$string['linkstatus_unchecked'] = 'Not checked';
$string['internalLinks'] = 'Internal links';
$string['internallinks'] = 'Internal links';
$string['keyword'] = 'Keyword';
$string['keyworddensity'] = 'Keyword density';
$string['keywordfrequency'] = 'Keyword frequency';
$string['keywordseoscore'] = 'Keywords SEO score';
$string['keywordsoverride'] = 'Override keywords';
$string['keywordwithtitle'] = 'Keyword with title';
$string['main_keyword'] = 'Main keyword';
$string['meta_description'] = 'Meta description';
$string['metadescription'] = 'Meta description';
$string['metakeyword'] = 'Meta keyword';
$string['metasubkeywords'] = 'Meta sub keyword';
$string['minorwarnings'] = 'Minor warnings';
$string['override_concat'] = 'Append to existence values';
$string['override_notexist'] = 'Use only if no dynamic value generated';
$string['override_replace'] = 'Replace with these values';
$string['overridetitle'] = 'Override title';
$string['pagetitle'] = 'Page title';
$string['pageurl'] = 'Page url';
$string['parenttheme'] = 'Parent theme';
$string['parenttheme_help'] = 'Select a parent theme to use with the SEO theme.';
$string['pluginname'] = 'SEO';
$string['position'] = 'Position';
$string['privacy:metadata'] = 'The SEO theme does not store any personal data about any user.';
$string['public'] = 'Public';
$string['redirected'] = 'Redirected';
$string['redirectionurl'] = 'Redirection url';
$string['seoinfo'] = 'SEO info';
$string['seomanage'] = 'SEO manage';
$string['seoscore'] = 'SEO score';
$string['sitemap_generator_task'] = 'Generate sitemap and robots.txt';
$string['sub_keywords'] = 'Sub keywords';
$string['subkeywordswithtitle'] = 'Sub-keywords with title';
$string['title'] = 'Title';
$string['totallinks'] = 'Total links';
$string['uniqueexternallinks'] = 'Unique external links';
$string['uniqueinternallinks'] = 'Unique internal links';
$string['warnings'] = 'Warnings';
$string['wordcount'] = 'Words count';
$string['seotoggler'] = 'SEO Manager &#9650;';

$string['insitemap'] = 'Include in sitemap';
$string['schema_markup'] = 'Markup schema';
$string['custompagessitemap'] = 'Custom pages in sitemap';
$string['custompagessitemap_desc'] = 'Add local urls or relative urls (ex. \local\page\mycutompage.php?id=1) separated by new line.';
$string['pageloadinginfo'] = 'Page loading information';
$string['loadtime'] = 'Loading time';
$string['pagesize'] = 'Loading size';
$string['invalid'] = 'Invalid';
$string['notathostroot'] = 'This site is in a folder of its host. Search engines only read robots.txt at the root of the host, so a robots.txt in this folder is ignored: use the rewrite rules at the root of the host.';
$string['notwritable'] = '{$a} is not writable';
$string['notwritablebadge'] = 'Not writable';
$string['rewrite'] = 'Serve robots.txt and the sitemap through PHP';
$string['rewrite_desc'] = 'Tick this after adding the rewrite rules to the web server (see below). The theme then answers /robots.txt and /sitemap.xml itself and stops writing files to the web root. When the scheduled task finds that the rules do not work, it writes the files as before.';
$string['rewritefailed'] = 'The rewrite rules do not work for {$a}: the files are written to the web root instead.';
$string['rewritehelp'] = 'Rewrite rules';
$string['rewritehelp_after'] = 'Reload the web server after changing its configuration, then use the test button. Keep the rules before the rules of Moodle, if any.';
$string['rewritehelp_intro'] = 'Add one of these rule sets to your web server so that these addresses are answered by the theme:';
$string['rewritemode_files'] = 'robots.txt and the sitemap are written as files to {$a} by the scheduled task, when it is writable.';
$string['rewritemode_rewrite'] = 'robots.txt and the sitemap are served through PHP. The scheduled task checks the rewrite rules and writes files again if they stop working.';
$string['rewriteserver_apache'] = 'Apache or LiteSpeed';
$string['rewriteserver_iis'] = 'IIS';
$string['rewriteserver_nginx'] = 'Nginx';
$string['rewritesetup'] = 'Setup';
$string['rewritesetup_desc'] = 'How robots.txt and the sitemap reach search engines.';
$string['rewritetest'] = 'Test the rewrite rules';
$string['rewritetest_fail'] = 'Not working';
$string['rewritetest_failed'] = 'The rewrite rules do not work yet. While they fail, the scheduled task keeps writing the files to the web root.';
$string['rewritetest_ok'] = 'The rewrite rules work, you can tick the box.';
$string['rewritetest_pass'] = 'Working';
$string['rewriteworking'] = 'The rewrite rules work: robots.txt and the sitemap are served through PHP.';
$string['rewritewhere_apache_host'] = 'robots.txt: in the .htaccess file of the document root of the host ({$a->host}), or in its virtual host. Needs mod_rewrite.';
$string['rewritewhere_apache_root'] = 'In the .htaccess file of {$a->dirroot}, or in the virtual host. Needs mod_rewrite.';
$string['rewritewhere_apache_site'] = 'Sitemap: in the .htaccess file of {$a->dirroot}, the folder of Moodle, before its other rules.';
$string['rewritewhere_iis'] = 'In the system.webServer section of web.config at the root of the site, with the URL Rewrite module.';
$string['rewritewhere_nginx'] = 'In the server block, before the location blocks.';
$string['robotsheading'] = 'Robots.txt and sitemap';
$string['robotsheading_desc'] = 'The sitemap lists the pages that visitors who are not logged in can open. It is rebuilt by the scheduled task.';
$string['robotstxt'] = 'Robots.txt rules';
$string['robotstxt_desc'] = 'The rules of robots.txt. The Sitemap line is added or updated automatically. Leave empty for the default rules. A robots.txt written by hand in the web root is replaced by these rules.';
$string['writable'] = 'Writable';
$string['robots_nofollow'] = 'Robots: do not follow the links (nofollow)';
$string['robots_noarchive'] = 'Robots: do not show a cached copy (noarchive)';
$string['robots_nosnippet'] = 'Robots: do not show a text snippet (nosnippet)';
$string['robots_noimageindex'] = 'Robots: do not index the images (noimageindex)';
$string['robots_notranslate'] = 'Robots: do not offer translation (notranslate)';
$string['robots_maximagepreview'] = 'Robots: allow large image previews (max-image-preview:large)';
$string['sharingheading'] = 'Sharing and structured data';
$string['sharingheading_desc'] = 'Used by the Open Graph and Twitter card tags and the schema.org markup of the pages.';
$string['twittersite'] = 'Twitter / X handle';
$string['twittersite_desc'] = 'The account of the site, like @mysite. Leave empty to omit the twitter:site tag.';
$string['shareimage'] = 'Default share image';
$string['shareimage_desc'] = 'The image shown when a page without its own image is shared. The site logo is used when empty.';
$string['socialprofiles'] = 'Social profile urls';
$string['socialprofiles_desc'] = 'Urls of the social profiles of the site, one per line. They are added to the Organization markup of the front page.';
$string['socialprofiles_invalid'] = 'Not a valid http(s) url: {$a}';

// The analyzer.
$string['analyse'] = 'Analyse';
$string['analysedon'] = 'Analysed on {$a}';
$string['analysedtime'] = 'Analysed on';
$string['analyseurl'] = 'Page of the site';
$string['analysisreport'] = 'SEO analysis report';
$string['analysisreport_desc'] = 'The pages analysed by the SEO analyzer, as search engines see them. The scheduled task analyses the pages of the sitemap a few at a time; you can also analyse any page of the site here or from its SEO panel.';
$string['analysisresults'] = 'Analysis';
$string['analyzerheading'] = 'SEO analyzer';
$string['analyzerheading_desc'] = 'The analyzer reads the pages as search engines see them. See the <a href="{$a}">SEO analysis report</a>.';
$string['backtoreport'] = 'Back to the report';
$string['crawlbatch'] = 'Pages analysed per run';
$string['crawlbatch_desc'] = 'How many pages of the sitemap the scheduled task analyses each time it runs (every 30 minutes). 0 stops the automatic analysis.';
$string['crawlinterval'] = 'Analyse pages again after';
$string['crawlinterval_desc'] = 'The scheduled task analyses a page again when its last analysis is older than this.';
$string['crawltask'] = 'Analyse the pages of the sitemap';
$string['desktop'] = 'Desktop';
$string['editinplace'] = 'Edit title and description';
$string['metasaved'] = 'The title and description are saved. They show on the page from now on.';
$string['mobile'] = 'Mobile';
$string['notlocalurl'] = 'Only pages of this site can be analysed.';
$string['openpage'] = 'Open';
$string['pagespeed'] = 'PageSpeed Insights';
$string['problems'] = 'Problems';
$string['psi_accessibility'] = 'Accessibility';
$string['psi_bestpractices'] = 'Best practices';
$string['psi_cls'] = 'Cumulative Layout Shift';
$string['psi_fcp'] = 'First Contentful Paint';
$string['psi_lcp'] = 'Largest Contentful Paint';
$string['psi_performance'] = 'Performance';
$string['psi_run_desktop'] = 'Test on desktop';
$string['psi_run_mobile'] = 'Test on mobile';
$string['psi_seo'] = 'SEO';
$string['psi_si'] = 'Speed Index';
$string['psi_tbt'] = 'Total Blocking Time';
$string['psiapikey'] = 'PageSpeed Insights API key';
$string['psiapikey_desc'] = 'Optional. A Google API key with the PageSpeed Insights API enabled. Only pages the analyzer found open to search engines are tested, and results are kept for a day.';
$string['psidailylimit'] = 'PageSpeed tests per day';
$string['psidailylimit_desc'] = 'The most PageSpeed Insights requests sent in one day.';
$string['psierror'] = 'PageSpeed Insights failed: {$a}';
$string['psilimit'] = 'The daily limit of PageSpeed Insights tests is reached. Try again tomorrow.';
$string['psinotenabled'] = 'PageSpeed Insights is not set up: add an API key in the settings of the theme.';
$string['psinotpublic'] = 'Only analysed pages open to search engines can be tested with PageSpeed Insights.';
$string['reanalyse'] = 'Analyse again';
$string['serpcut'] = 'cut in the results';
$string['serppreview'] = 'Search result preview';
$string['socialfacebook'] = 'Facebook, LinkedIn, WhatsApp';
$string['socialnoimage'] = 'No image';
$string['socialpreview'] = 'Shared link preview';
$string['socialx'] = 'X (Twitter)';

// Results of the checks of the analyzer.
$string['check_accessible_error'] = 'The page answers with the HTTP error {$a}: search engines can not read it.';
$string['check_accessible_failed'] = 'The page could not be read: {$a}';
$string['check_accessible_login'] = 'Search engines are sent to the login page: they can not read this page.';
$string['check_accessible_ok'] = 'Search engines can open the page.';
$string['check_accessible_redirect'] = 'The page redirects search engines to {$a}.';
$string['check_canonical_missing'] = 'The page declares no canonical URL.';
$string['check_canonical_ok'] = 'The canonical URL is the address of the page: {$a}';
$string['check_canonical_other'] = 'The canonical URL points to another address: {$a}';
$string['check_contentlength_ok'] = 'The page has {$a} words, enough text for search engines.';
$string['check_contentlength_short'] = 'The page has only {$a} words. Aim for at least 300.';
$string['check_contentlength_veryshort'] = 'The page has only {$a} words. Add more content, 300 words or more is recommended.';
$string['check_description_long'] = 'The meta description has {$a->length} characters: search results cut it after about {$a->max}.';
$string['check_description_missing'] = 'The page has no meta description.';
$string['check_description_ok'] = 'The meta description has {$a->length} characters.';
$string['check_description_short'] = 'The meta description has only {$a->length} characters. Aim for {$a->min} to {$a->max}.';
$string['check_focuskeyword_missing'] = 'No focus keyword is set. Add it as the first keyword of the page.';
$string['check_focuskeyword_ok'] = 'The focus keyword is "{$a}".';
$string['check_headings_missing'] = 'The page has no main heading (h1).';
$string['check_headings_multiple'] = 'The page has {$a} main headings (h1). Use only one.';
$string['check_headings_nosub'] = 'The text is long but has no subheadings (h2 or h3). Structure it with subheadings.';
$string['check_headings_ok'] = 'The page has one main heading (h1).';
$string['check_imagesalt_missing'] = '{$a->missing} of {$a->total} images have no alternative text.';
$string['check_imagesalt_nokeyword'] = 'No image alternative text contains the focus keyword "{$a}".';
$string['check_imagesalt_none'] = 'The page has no images.';
$string['check_imagesalt_ok'] = 'All {$a} images have an alternative text.';
$string['check_indexable_body'] = 'The content of the page has a robots meta tag ({$a}), from pasted HTML for example. Search engines may obey it: remove it from the content.';
$string['check_indexable_no'] = 'The robots meta tag ({$a}) forbids search engines to index the page.';
$string['check_indexable_ok'] = 'Search engines may index the page.';
$string['check_keyworddensity_high'] = 'The focus keyword is used too often ({$a->count} times, {$a->density}% of the words). This looks like keyword stuffing.';
$string['check_keyworddensity_low'] = 'The focus keyword is used too rarely ({$a->count} times, {$a->density}% of the words). Aim for 0.5% to 3%.';
$string['check_keyworddensity_notext'] = 'The page has no text to measure the keyword density.';
$string['check_keyworddensity_ok'] = 'The focus keyword density is good ({$a->count} times, {$a->density}% of the words).';
$string['check_keywordindescription_missing'] = 'The focus keyword "{$a}" is not in the meta description.';
$string['check_keywordindescription_ok'] = 'The focus keyword "{$a}" is in the meta description.';
$string['check_keywordinheadings_missing'] = 'None of the subheadings contains the focus keyword "{$a}".';
$string['check_keywordinheadings_none'] = 'The page has no subheadings (h2 or h3).';
$string['check_keywordinheadings_ok'] = 'The focus keyword "{$a}" is in a subheading.';
$string['check_keywordinintro_missing'] = 'The focus keyword "{$a}" is not in the introduction of the content.';
$string['check_keywordinintro_ok'] = 'The focus keyword "{$a}" is in the introduction of the content.';
$string['check_keywordintitle_missing'] = 'The focus keyword "{$a}" is not in the title.';
$string['check_keywordintitle_ok'] = 'The focus keyword "{$a}" is in the title.';
$string['check_keywordintitle_start'] = 'The title starts with the focus keyword "{$a}".';
$string['check_links_emptytext'] = '{$a} links have no text. Describe where each link goes.';
$string['check_links_nointernal'] = 'The content has no link to another page of your site.';
$string['check_links_none'] = 'The content has no links.';
$string['check_links_ok'] = 'The content has {$a->internal} internal and {$a->external} external links.';
$string['check_nokeyword'] = 'Set a focus keyword (the first keyword of the page) to run this check.';
$string['check_performance_ok'] = 'The page was served in {$a->time} s and its HTML is {$a->size}.';
$string['check_performance_size'] = 'The HTML of the page is very big ({$a}). Keep it under 2 MB.';
$string['check_performance_slow'] = 'The page took {$a} seconds to load. Aim for less than 3 seconds.';
$string['check_performance_unknown'] = 'The load time and size of the page are not known.';
$string['check_readability_long'] = 'The sentences are a bit long ({$a} words on average). Aim for 20 words or fewer.';
$string['check_readability_longparagraphs'] = '{$a} paragraphs are longer than 150 words. Split them.';
$string['check_readability_notext'] = 'The page has no text to measure the readability.';
$string['check_readability_ok'] = 'The text is easy to read ({$a} words per sentence on average).';
$string['check_readability_verylong'] = 'The sentences are too long ({$a} words on average). Shorten them to 20 words or fewer.';
$string['check_secondarykeywords_missing'] = 'These keywords are not used in the content: {$a}';
$string['check_secondarykeywords_none'] = 'The page has no other keywords.';
$string['check_secondarykeywords_ok'] = 'The other keywords are used in the content: {$a}';
$string['check_social_missing'] = 'The Open Graph title or description is missing, so shared links look poor.';
$string['check_social_noimage'] = 'The Open Graph image is missing, so shared links have no picture.';
$string['check_social_ok'] = 'The Open Graph title, description and image are set.';
$string['check_structureddata_invalid'] = '{$a} structured data (JSON-LD) blocks are not valid JSON.';
$string['check_structureddata_none'] = 'The page has no structured data (JSON-LD).';
$string['check_structureddata_ok'] = 'The page has structured data: {$a}';
$string['check_title_long'] = 'The title has {$a->length} characters: search results cut it after about {$a->max}.';
$string['check_title_missing'] = 'The page has no title.';
$string['check_title_ok'] = 'The title has {$a->length} characters.';
$string['check_title_short'] = 'The title has only {$a->length} characters. Aim for {$a->min} to {$a->max}.';
