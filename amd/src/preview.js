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
 * Previews of the page in the search results and in shared links.
 *
 * Search engines cut the title and the description by their width in pixels, not by
 * characters: the texts are measured with the fonts of the results page. The title and
 * description can be edited in place and saved as the SEO settings of the page.
 *
 * @module     theme_seo/preview
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import Ajax from 'core/ajax';
import {add as addToast} from 'core/toast';
import {exception} from 'core/notification';
import {getString, getStrings} from 'core/str';

/** Widths of the results, in pixels. */
export const LIMITS = {
    desktop: {
        title: {font: '20px Arial', width: 600, cardwidth: 652},
        description: {font: '14px Arial', width: 920},
    },
    mobile: {
        title: {font: '18px Arial', width: 640, cardwidth: 360},
        description: {font: '14px Arial', width: 680},
    },
};

let canvas = null;

/**
 * Width of a text in pixels.
 *
 * @param {String} text
 * @param {String} font
 * @returns {Number}
 */
export const measure = (text, font) => {
    canvas = canvas || document.createElement('canvas');
    const context = canvas.getContext('2d');
    context.font = font;
    return Math.round(context.measureText(text).width);
};

/**
 * Cut a text at a word to fit a width, like the search results do.
 *
 * @param {String} text
 * @param {String} font
 * @param {Number} width
 * @returns {String}
 */
export const truncate = (text, font, width) => {
    if (measure(text, font) <= width) {
        return text;
    }
    const words = text.split(/\s+/);
    let low = 0;
    let high = words.length;
    // The longest run of words that fits with the ellipsis.
    while (low < high) {
        const middle = Math.ceil((low + high) / 2);
        if (measure(words.slice(0, middle).join(' ') + ' …', font) <= width) {
            low = middle;
        } else {
            high = middle - 1;
        }
    }
    return (low ? words.slice(0, low).join(' ') : text.substring(0, 10)) + ' …';
};

/**
 * The address as shown in the results: host › path › segments.
 *
 * @param {String} url
 * @returns {String}
 */
const displayUrl = (url) => {
    try {
        const parsed = new URL(url);
        const segments = parsed.pathname.split('/').filter((segment) => segment !== '');
        return [parsed.host, ...segments].join(' › ');
    } catch (e) {
        return url;
    }
};

/**
 * The value of a social property.
 *
 * @param {Array<{name:String, value:String}>} social
 * @param {String} name
 * @returns {String}
 */
const socialValue = (social, name) => (social.find((item) => item.name === name) || {}).value || '';

/**
 * Show the previews of a page analysis.
 *
 * @param {HTMLElement} region the analysis region
 * @param {Object} data the analysis, see theme_seo_analyze_page
 * @param {Number} contextId context of the page, to save the texts
 */
export const init = async(region, data, contextId) => {
    const serpRegion = region.querySelector('[data-region="serp-preview"]');
    const socialRegion = region.querySelector('[data-region="social-preview"]');
    const social = data.social || [];

    if (serpRegion) {
        const {html, js} = await Templates.renderForPromise('theme_seo/serp_preview', {
            dir: data.dir,
            sitename: socialValue(social, 'og:site_name') || new URL(data.url).host,
            displayurl: displayUrl(data.url),
            title: data.title,
            description: data.description,
            canedit: !!contextId,
        });
        Templates.replaceNodeContents(serpRegion, html, js);
        await bindSerp(serpRegion, data, contextId);
    }

    if (socialRegion) {
        const image = socialValue(social, 'og:image') || socialValue(social, 'twitter:image');
        const {html, js} = await Templates.renderForPromise('theme_seo/social_preview', {
            dir: data.dir,
            domain: new URL(data.url).host,
            title: socialValue(social, 'og:title') || data.title,
            description: socialValue(social, 'og:description') || data.description,
            image: image,
            largeimage: socialValue(social, 'twitter:card') !== 'summary',
        });
        Templates.replaceNodeContents(socialRegion, html, js);
    }
};

/**
 * Bind the mode buttons and the in place editing of the search result preview.
 *
 * @param {HTMLElement} root
 * @param {Object} data
 * @param {Number} contextId
 */
const bindSerp = async(root, data, contextId) => {
    const [titleLabel, descriptionLabel, cutLabel] = await getStrings([
        {key: 'pagetitle', component: 'theme_seo'},
        {key: 'metadescription', component: 'theme_seo'},
        {key: 'serpcut', component: 'theme_seo'},
    ]);
    const card = root.querySelector('.theme-seo-serp__card');
    const titleNode = root.querySelector('[data-region="serp-title"]');
    const descriptionNode = root.querySelector('[data-region="serp-description"]');
    const measureNode = root.querySelector('[data-region="serp-measure"]');
    const texts = {title: data.title, description: data.description};
    let mode = 'desktop';
    let editing = false;

    const render = () => {
        const limits = LIMITS[mode];
        card.style.maxWidth = limits.title.cardwidth + 'px';
        const current = editing ? {title: titleNode.innerText.trim(), description: descriptionNode.innerText.trim()} : texts;
        if (!editing) {
            titleNode.textContent = truncate(texts.title, limits.title.font, limits.title.width);
            descriptionNode.textContent = truncate(texts.description, limits.description.font, limits.description.width);
        }
        const titleWidth = measure(current.title, limits.title.font);
        const descriptionWidth = measure(current.description, limits.description.font);
        const line = (label, width, limit) => {
            const over = width > limit;
            return `<span class="${over ? 'text-danger' : 'text-success'}">${label}: ${width} / ${limit} px` +
                `${over ? ' – ' + cutLabel : ''}</span>`;
        };
        measureNode.innerHTML = line(titleLabel, titleWidth, limits.title.width) + ' · ' +
            line(descriptionLabel, descriptionWidth, limits.description.width);
    };

    const setEditing = (value) => {
        editing = value;
        [titleNode, descriptionNode].forEach((node) => {
            node.contentEditable = value ? 'true' : 'false';
            node.classList.toggle('border', value);
        });
        if (value) {
            titleNode.textContent = texts.title;
            descriptionNode.textContent = texts.description;
            titleNode.focus();
        }
        root.querySelector('[data-action="serp-edit"]')?.classList.toggle('d-none', value);
        root.querySelector('[data-action="serp-save"]')?.classList.toggle('d-none', !value);
        root.querySelector('[data-action="serp-cancel"]')?.classList.toggle('d-none', !value);
        render();
    };

    root.addEventListener('input', () => {
        if (editing) {
            render();
        }
    });
    root.addEventListener('keydown', (e) => {
        // One line texts.
        if (editing && e.key === 'Enter') {
            e.preventDefault();
        }
    });

    root.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action]');
        if (!button) {
            return;
        }
        const action = button.dataset.action;
        if (action === 'serp-mode') {
            mode = button.dataset.mode;
            root.dataset.mode = mode;
            root.querySelectorAll('[data-action="serp-mode"]').forEach((other) => {
                other.classList.toggle('active', other === button);
                other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
            });
            render();
        } else if (action === 'serp-edit') {
            setEditing(true);
        } else if (action === 'serp-cancel') {
            setEditing(false);
        } else if (action === 'serp-save') {
            const title = titleNode.innerText.trim();
            const description = descriptionNode.innerText.trim();
            button.disabled = true;
            Ajax.call([{methodname: 'theme_seo_save_meta', args: {url: data.url, contextid: contextId, title, description}}])[0]
                .then(() => {
                    texts.title = title || data.title;
                    texts.description = description || data.description;
                    setEditing(false);
                    return getString('metasaved', 'theme_seo');
                })
                .then((message) => addToast(message))
                .catch(exception)
                .finally(() => {
                    button.disabled = false;
                });
        }
    });

    render();
};
