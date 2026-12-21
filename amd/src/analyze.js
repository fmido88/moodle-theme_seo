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
 * SEO analysis of the current page in the SEO panel: the analysis runs on the server,
 * this module shows it, the previews, PageSpeed results and checks the links.
 *
 * @module     theme_seo/analyze
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import Ajax from 'core/ajax';
import {exception} from 'core/notification';
import {getStrings} from 'core/str';
import Pending from 'core/pending';
import {init as previewInit} from 'theme_seo/preview';

/**
 * Show the analysis of a page in a region.
 *
 * @param {HTMLElement} region
 * @param {String} url the url of the page
 * @param {Number} contextId the context of the page
 * @param {Boolean} refresh analyse again instead of showing the stored analysis
 */
const load = async(region, url, contextId, refresh) => {
    // Until everything is shown: tests wait for it, and no request is left running.
    const pending = new Pending('theme_seo/analyze:load');
    try {
        await show(region, url, contextId, refresh);
    } finally {
        pending.resolve();
    }
};

/**
 * Get the analysis of a page and show it, with its previews and checked links.
 *
 * @param {HTMLElement} region
 * @param {String} url the url of the page
 * @param {Number} contextId the context of the page
 * @param {Boolean} refresh analyse again instead of showing the stored analysis
 */
const show = async(region, url, contextId, refresh) => {
    const {html: loading} = await Templates.renderForPromise('core/loading', {});
    region.innerHTML = loading;

    const data = await Ajax.call([{methodname: 'theme_seo_analyze_page', args: {url, refresh, contextid: contextId || 0}}])[0];

    const links = fixLinks(data.links);
    const internal = links.filter((link) => link.internal);
    const external = links.filter((link) => !link.internal);
    const [uniqueInternal, duplicateInternal] = splitDuplicates(internal);
    const [uniqueExternal, duplicateExternal] = splitDuplicates(external);

    const context = {
        ...data,
        analysedtime: new Date(data.timeanalysed * 1000).toLocaleString(document.documentElement.lang || undefined),
        scoregood: data.scorelevel === 'good',
        scoreaverage: data.scorelevel === 'average',
        scorepoor: data.scorelevel === 'poor',
        problems: data.results.filter((result) => result.isproblem),
        warnings: data.results.filter((result) => result.iswarning),
        goods: data.results.filter((result) => result.isgood),
        infos: data.results.filter((result) => result.isinfo),
        internalcount: internal.length,
        externalcount: external.length,
        uniqueinternalcount: uniqueInternal.length,
        duplicateinternalcount: duplicateInternal.length,
        uniqueexternalcount: uniqueExternal.length,
        duplicateexternalcount: duplicateExternal.length,
    };
    const {html, js} = await Templates.renderForPromise('theme_seo/seo-info', context);
    Templates.replaceNodeContents(region, html, js);

    const previews = previewInit(region, data, contextId).catch(exception);

    const lists = {
        uniqueinternallinks: uniqueInternal,
        duplicateinternallinks: duplicateInternal,
        uniqueexternallinks: uniqueExternal,
        duplicateexternallinks: duplicateExternal,
    };
    await Promise.all([previews, ...Object.entries(lists).map(([key, list]) =>
        validateLinks(list)
            .then((results) => Templates.renderForPromise('theme_seo/links-list', {links: results}))
            .then(({html, js}) => {
                const placeholder = region.querySelector(`[data-placeholder="${key}"]`);
                if (placeholder) {
                    Templates.replaceNodeContents(placeholder, html, js);
                }
                return null;
            })
            .catch(exception)
    )]);
};

/**
 * Run PageSpeed Insights.
 *
 * @param {HTMLElement} region
 * @param {String} url
 * @param {String} strategy
 */
const runPagespeed = async(region, url, strategy) => {
    const target = region.querySelector('[data-region="psi"]');
    const {html: loading} = await Templates.renderForPromise('core/loading', {});
    target.insertAdjacentHTML('afterbegin', `<div data-psi-loading>${loading}</div>`);
    try {
        const result = await Ajax.call([{methodname: 'theme_seo_pagespeed', args: {url, strategy}}])[0];
        const {html, js} = await Templates.renderForPromise('theme_seo/psi_result', result);
        target.querySelectorAll(`[data-strategy="${strategy}"]`).forEach((node) => node.remove());
        Templates.prependNodeContents(target, html, js);
    } finally {
        target.querySelector('[data-psi-loading]')?.remove();
    }
};

/**
 * Ask Google, or IndexNow, about the page.
 *
 * @param {HTMLElement} region
 * @param {String} url
 * @param {String} action
 */
const runGoogle = async(region, url, action) => {
    const target = region.querySelector('[data-region="google"]');
    const {html: loading} = await Templates.renderForPromise('core/loading', {});
    target.insertAdjacentHTML('afterbegin', `<div data-google-loading>${loading}</div>`);
    try {
        const result = await Ajax.call([{methodname: 'theme_seo_google_action', args: {url, action}}])[0];
        const {html, js} = await Templates.renderForPromise('theme_seo/google_result', {...result, action});
        target.querySelectorAll(`[data-google-result="${action}"]`).forEach((node) => node.remove());
        Templates.prependNodeContents(target, html, js);
    } finally {
        target.querySelector('[data-google-loading]')?.remove();
    }
};

/**
 * Show the analysis of the current page and bind its buttons.
 *
 * @param {String} url the url of the page
 * @param {Number} contextId the context of the page
 */
export const init = (url, contextId) => {
    const region = document.querySelector('.seo-info-details');
    if (!region || region.dataset.analysisBound) {
        return;
    }
    region.dataset.analysisBound = '1';

    region.addEventListener('click', (e) => {
        const reanalyse = e.target.closest('[data-action="theme-seo-reanalyse"]');
        if (reanalyse) {
            e.preventDefault();
            load(region, url, contextId, true).catch(exception);
            return;
        }
        const google = e.target.closest('[data-action="theme-seo-google"]');
        if (google) {
            e.preventDefault();
            google.disabled = true;
            runGoogle(region, url, google.dataset.google)
                .catch(exception)
                .finally(() => {
                    google.disabled = false;
                });
            return;
        }
        const psi = e.target.closest('[data-action="theme-seo-psi"]');
        if (psi) {
            e.preventDefault();
            psi.disabled = true;
            runPagespeed(region, url, psi.dataset.strategy)
                .catch(exception)
                .finally(() => {
                    psi.disabled = false;
                });
        }
    });

    load(region, url, contextId, false).catch(exception);
};

/**
 * Split links in the first link to each address and the repeated ones.
 *
 * @param {Array} links
 * @returns {Array[]} unique and duplicate links
 */
const splitDuplicates = (links) => {
    const seen = new Set();
    const unique = [];
    const duplicate = [];
    links.forEach((link) => {
        if (seen.has(link.href)) {
            duplicate.push(link);
        } else {
            seen.add(link.href);
            unique.push(link);
        }
    });
    return [unique, duplicate];
};

/**
 * Prepare the links for the checker: in-page anchors get the url of the page.
 *
 * @param {Array<{text:String, href:String, internal:Boolean}>} links
 * @returns {Array}
 */
const fixLinks = (links) => links.map((link) => {
    const href = (link.href || '').trim();
    const fixed = {href: href, text: (link.text || '').trim(), internal: link.internal};

    if (href.startsWith('#')) {
        // In page anchors: remember the target to look it up in the page, the server only checks the page itself.
        fixed.anchor = decodeURIComponent(href.substring(1));
        const url = new URL(window.location.href);
        url.hash = href;
        fixed.href = url.toString();
    }

    if (!fixed.text) {
        fixed.text = fixed.href;
    }

    return fixed;
});

/**
 * Whether an in page anchor target exists.
 *
 * @param {String} anchor
 * @returns {Boolean}
 */
const anchorExists = (anchor) => {
    if (!anchor || anchor === 'top') {
        // Empty and #top anchors scroll to the top of the page.
        return true;
    }
    return document.getElementById(anchor) !== null || document.getElementsByName(anchor).length > 0;
};

/**
 * Check a list of links on the server.
 *
 * @param {{text:String, href:String, anchor:?String}[]} links
 * @returns {Promise<Array>}
 */
const validateLinks = async(links) => {
    if (!links.length) {
        return links;
    }

    // The web service only accepts href and text.
    const args = links.map((link) => ({href: link.href, text: link.text}));
    let results = await Ajax.call([{methodname: 'theme_seo_validate_link', args: {links: args}}])[0];
    results = results.map((result, i) => {
        const anchor = links[i].anchor;
        if (anchor !== undefined && result.valid && !anchorExists(anchor)) {
            result.valid = false;
            result.status = 'missinganchor';
        }
        return result;
    });

    // The string id can not be built in the template: the JS str helper does not render it.
    const statuses = [...new Set(results.map((result) => result.status).filter((status) => status))];
    const labels = await getStrings(statuses.map((status) => ({key: 'linkstatus_' + status, component: 'theme_seo'})));
    const byStatus = {};
    statuses.forEach((status, i) => {
        byStatus[status] = labels[i];
    });
    return results.map((result) => ({...result, statuslabel: byStatus[result.status] || result.status}));
};
