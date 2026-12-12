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
 * Rewrite rules setup on the settings page: show the rules in a modal and test them.
 *
 * @module     theme_seo/rewrite
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Modal from 'core/modal';
import Templates from 'core/templates';
import {getString} from 'core/str';
import {exception} from 'core/notification';

/**
 * Show the rewrite rules.
 *
 * @param {HTMLElement} root
 */
const showHelp = async(root) => {
    const modal = await Modal.create({
        title: getString('rewritehelp', 'theme_seo'),
        body: root.querySelector('[data-region="rewrite-help"]').innerHTML,
        large: true,
        removeOnClose: true,
    });
    modal.show();
};

/**
 * Test the rewrite rules and show the results.
 *
 * @param {HTMLElement} root
 * @param {HTMLButtonElement} button
 */
const runTest = async(root, button) => {
    const region = root.querySelector('[data-region="rewrite-results"]');
    button.disabled = true;
    try {
        const {html: loading} = await Templates.renderForPromise('core/loading', {});
        region.innerHTML = loading;
        const results = await Ajax.call([{methodname: 'theme_seo_test_rewrite', args: {}}])[0];
        const works = results.length > 0 && results.every((result) => result.ok);
        const {html, js} = await Templates.renderForPromise('theme_seo/rewrite_results', {results, works});
        Templates.replaceNodeContents(region, html, js);
    } catch (error) {
        region.innerHTML = '';
        exception(error);
    } finally {
        button.disabled = false;
    }
};

/**
 * Bind the buttons.
 *
 * @param {string} rootId
 */
export const init = (rootId) => {
    const root = document.getElementById(rootId);
    if (!root) {
        return;
    }
    root.addEventListener('click', (e) => {
        const help = e.target.closest('[data-action="theme-seo-rewrite-help"]');
        if (help) {
            e.preventDefault();
            showHelp(root).catch(exception);
            return;
        }
        const test = e.target.closest('[data-action="theme-seo-rewrite-test"]');
        if (test) {
            e.preventDefault();
            runTest(root, test);
        }
    });
};
