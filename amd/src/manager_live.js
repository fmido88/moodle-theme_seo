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
 * Live preview of the SEO manager: while the form is edited, the search result and the scores of the page are
 * computed again with the draft settings (nothing is saved).
 *
 * @module     theme_seo/manager_live
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Templates from 'core/templates';
import {exception as displayException} from 'core/notification';
import {getStrings} from 'core/str';
import {LIMITS, measure, truncate} from 'theme_seo/preview';

const DELAY = 700;

/** The robots directives of the form fields robots_<key>. */
const ROBOTS = {
    nofollow: 'nofollow',
    noarchive: 'noarchive',
    nosnippet: 'nosnippet',
    noimageindex: 'noimageindex',
    notranslate: 'notranslate',
    maximagepreview: 'max-image-preview:large',
};

/**
 * The value of a field of the form.
 *
 * @param {HTMLFormElement} form
 * @param {String} name
 * @returns {String}
 */
const value = (form, name) => {
    const field = form.elements[name];
    return field && field.value !== undefined ? String(field.value) : '';
};

/**
 * Whether a checkbox of the form is checked.
 *
 * @param {HTMLFormElement} form
 * @param {String} name
 * @returns {Boolean}
 */
const checked = (form, name) => {
    const fields = form.querySelectorAll(`input[type="checkbox"][name="${name}"]`);
    return Array.from(fields).some((field) => field.checked);
};

/**
 * The settings being edited, as the service takes them.
 *
 * @param {HTMLFormElement} form
 * @returns {Object}
 */
/* eslint-disable camelcase -- the names are the ones of the web service parameters. */
export const collect = (form) => ({
    indexable: checked(form, 'indexable'),
    title: value(form, 'title'),
    overridetitle: parseInt(value(form, 'overridetitle'), 10) || 0,
    meta_description: value(form, 'meta_description'),
    overridedesc: parseInt(value(form, 'overridedesc'), 10) || 0,
    main_keyword: value(form, 'main_keyword'),
    sub_keywords: value(form, 'sub_keywords'),
    overridekeys: parseInt(value(form, 'overridekeys'), 10) || 0,
    robots: Object.keys(ROBOTS).filter((key) => checked(form, `robots_${key}`)).map((key) => ROBOTS[key]),
    author: value(form, 'author'),
    schema_data: value(form, 'schema_data'),
    // The JSON of the structured data editor shows what its fields make, it is not a second source.
    schema_markup: form.elements.schema_markup && form.elements.schema_markup.dataset.synced ? '' : value(form, 'schema_markup'),
});
/* eslint-enable camelcase */

/**
 * The class of a badge for a score level.
 *
 * @param {String} level good, average or poor
 * @returns {String}
 */
const badgeClass = (level) => ({good: 'bg-success', average: 'bg-warning text-dark', poor: 'bg-danger'}[level] || 'bg-secondary');

/**
 * Show the scores of the three groups with the change since the last update.
 *
 * @param {HTMLElement} region
 * @param {Array} groups
 * @param {Object} previous score of each group before
 * @returns {Object} the scores shown
 */
const showScores = (region, groups, previous) => {
    const scores = {};
    region.replaceChildren();
    groups.forEach((group) => {
        scores[group.key] = group.hasscore ? group.score : null;
        const item = document.createElement('div');
        item.className = 'text-center';
        item.dataset.group = group.key;
        const badge = document.createElement('span');
        badge.className = `badge fs-5 ${badgeClass(group.scorelevel)}`;
        badge.dataset.region = 'live-score';
        badge.textContent = group.hasscore ? String(group.score) : '–';
        item.append(badge);
        if (group.hasscore && previous[group.key] !== undefined && previous[group.key] !== null
                && previous[group.key] !== group.score) {
            const delta = group.score - previous[group.key];
            const change = document.createElement('small');
            change.className = `ms-1 ${delta > 0 ? 'text-success' : 'text-danger'}`;
            change.textContent = (delta > 0 ? '+' : '') + delta;
            item.append(change);
        }
        const label = document.createElement('div');
        label.className = 'small text-body-secondary';
        label.textContent = group.name;
        item.append(label);
        region.append(item);
    });
    return scores;
};

/**
 * Show the search result of the draft, cut by width like the results page does, and the measures.
 *
 * @param {HTMLElement} root
 * @param {Object} data the answer of the service
 * @param {String} mode desktop or mobile
 * @param {Object} strings
 */
const showResult = (root, data, mode, strings) => {
    const limits = LIMITS[mode];
    const card = root.querySelector('[data-region="live-card"]');
    card.style.maxWidth = `${limits.title.cardwidth}px`;
    card.dir = data.dir;

    const titleWidth = measure(data.title, limits.title.font);
    const descriptionWidth = measure(data.description, limits.description.font);
    // The description gets two lines on desktop and three on mobile.
    const descriptionLimit = limits.description.width;
    root.querySelector('[data-region="live-title"]').textContent = truncate(data.title, limits.title.font, limits.title.width);
    root.querySelector('[data-region="live-description"]').textContent =
        data.description ? truncate(data.description, limits.description.font, descriptionLimit) : strings.nodescription;

    const measureRegion = root.querySelector('[data-region="live-measure"]');
    const line = (label, width, limit) => {
        const item = document.createElement('div');
        item.className = width > limit ? 'text-danger' : 'text-success';
        item.textContent = `${label}: ${width} / ${limit} px${width > limit ? ` (${strings.cut})` : ''}`;
        return item;
    };
    measureRegion.replaceChildren(
        line(strings.title, titleWidth, limits.title.width),
        line(strings.description, descriptionWidth, descriptionLimit),
    );
};

/**
 * Show the results of the checks, keeping the tab the user was reading.
 *
 * @param {HTMLElement} region
 * @param {Array} groups
 */
const showGroups = async(region, groups) => {
    const current = region.querySelector('.theme-seo-groups .nav-link.active');
    const key = current ? current.dataset.group : null;
    groups.forEach((group) => {
        group.active = key ? group.key === key : group.active;
    });
    const {html, js} = await Templates.renderForPromise('theme_seo/analysis_groups', {groups});
    Templates.replaceNodeContents(region, html, js);
};

/**
 * Start the live preview.
 *
 * @param {Object} config url of the page, sitename and displayurl
 */
export const init = async(config) => {
    const root = document.querySelector('[data-region="live-preview"]');
    const form = document.querySelector('.theme-seo-manage-layout form.mform');
    if (!root || !form) {
        return;
    }

    const [title, description, cut, nodescription, updating, updated, failed] = await getStrings([
        {key: 'pagetitle', component: 'theme_seo'},
        {key: 'metadescription', component: 'theme_seo'},
        {key: 'serpcut', component: 'theme_seo'},
        {key: 'livenodescription', component: 'theme_seo'},
        {key: 'liveupdating', component: 'theme_seo'},
        {key: 'liveupdated', component: 'theme_seo'},
        {key: 'livefailed', component: 'theme_seo'},
    ]);
    const strings = {title, description, cut, nodescription};

    const status = root.querySelector('[data-region="live-status"]');
    let mode = 'desktop';
    let last = null;
    let scores = {};
    let timer = null;
    let sequence = 0;

    const update = async(refresh = false) => {
        const mine = ++sequence;
        status.textContent = updating;
        try {
            const data = await Ajax.call([{
                methodname: 'theme_seo_preview_draft',
                args: {url: config.url, fields: collect(form), refresh},
            }])[0];
            if (mine !== sequence) {
                // A newer edit is already running.
                return;
            }
            last = data;
            scores = showScores(root.querySelector('[data-region="live-scores"]'), data.groups, scores);
            showResult(root, data, mode, strings);
            await showGroups(root.querySelector('[data-region="live-groups"]'), data.groups);
            root.querySelector('[data-region="live-unreachable"]').classList.toggle('d-none', data.reachable);
            root.querySelector('[data-region="live-noindex"]').classList.toggle('d-none', data.indexable || !data.reachable);
            status.textContent = updated.replace('{$a}', new Date().toLocaleTimeString());
        } catch (error) {
            if (mine === sequence) {
                status.textContent = failed;
                displayException(error);
            }
        }
    };

    const schedule = () => {
        clearTimeout(timer);
        status.textContent = updating;
        timer = setTimeout(() => update(false), DELAY);
    };

    form.addEventListener('input', schedule);
    form.addEventListener('change', schedule);
    // The structured data editor changes a hidden field: it tells the form with this event.
    form.addEventListener('theme-seo:schema-changed', schedule);

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action]');
        if (!button) {
            return;
        }
        if (button.dataset.action === 'live-refresh') {
            clearTimeout(timer);
            update(true);
        } else if (button.dataset.action === 'live-mode') {
            mode = button.dataset.mode;
            root.querySelectorAll('[data-action="live-mode"]').forEach((other) => {
                other.classList.toggle('active', other === button);
                other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
            });
            if (last) {
                showResult(root, last, mode, strings);
            }
        }
    });

    update(false);
    focusRequested();
};

/**
 * Open the collapsed section of a form that contains an element.
 *
 * @param {HTMLElement} element
 */
const expandSection = (element) => {
    const container = element.closest('.collapse');
    if (!container || container.classList.contains('show')) {
        return;
    }
    const toggle = document.querySelector(`[data-bs-target="#${container.id}"], a[href="#${container.id}"]`);
    if (toggle) {
        toggle.click();
    } else {
        container.classList.add('show');
    }
};

/**
 * Scroll to and focus the field named by the focus parameter of the address (the fix buttons of the analyzer use it).
 */
const focusRequested = () => {
    const name = new URLSearchParams(window.location.search).get('focus');
    if (!name) {
        return;
    }
    const target = name === 'schema-editor' ?
        document.querySelector('[data-region="schema-editor"]') : document.getElementById(name);
    if (!target) {
        return;
    }
    expandSection(target);
    // The section needs a moment to open before the field can be reached.
    setTimeout(() => {
        target.scrollIntoView({behavior: 'smooth', block: 'center'});
        if (name !== 'schema-editor' && typeof target.focus === 'function') {
            target.focus({preventScroll: true});
        }
    }, 150);
};
