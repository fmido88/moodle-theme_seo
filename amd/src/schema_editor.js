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
 * Editor of the structured data (schema.org) of a page with inputs, no JSON needed.
 *
 * The form is built from the vocabulary of schema.org: any type can be added, each type offers the properties it has
 * with the input that fits the value (a menu for the standard choices, a calendar for dates, nested nodes for the
 * properties that take another type). What Google requires or recommends is marked. The entries are kept in the
 * hidden field schema_data. Advanced users can show the JSON field and write all the markup by hand: when it is not
 * empty it replaces everything else.
 *
 * @module     theme_seo/schema_editor
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import Ajax from 'core/ajax';
import {exception as displayException} from 'core/notification';

const SCHEMA = 'https://schema.org/';
const CACHE_KEY = 'theme_seo_schema_catalogue';

/** The nodes the page generates besides its main one. */
const HELPERS = ['BreadcrumbList', 'Organization', 'WebSite'];

/** The types offered first, the ones a teaching site uses. */
const COMMON = ['Course', 'CourseInstance', 'Event', 'FAQPage', 'HowTo', 'Article', 'ItemList', 'Quiz', 'Review',
    'AggregateRating', 'Person', 'Organization', 'EducationalOrganization', 'LocalBusiness', 'Product', 'Offer',
    'VideoObject', 'Book', 'Recipe', 'JobPosting', 'WebPage', 'ImageObject', 'Place'];

const STRINGS = ['se_add', 'se_addtype', 'se_addvalue', 'se_addproperty', 'se_remove', 'se_advanced', 'se_hideadvanced',
    'se_useautomatic', 'se_jsonkeep', 'se_empty', 'se_intro', 'se_sources', 'se_sourceshelp',
    'sf_sourcetitle', 'sf_sourceurl', 'se_addsource', 'se_needed', 'se_required', 'se_recommended', 'se_oneof',
    'se_common', 'se_alltypes', 'se_mainheading', 'se_mainhelp', 'se_choose', 'se_yes', 'se_no', 'se_loading',
    'se_loadfailed', 'se_addnode', 'se_nomain'];

/**
 * Create an element.
 *
 * @param {String} tag
 * @param {Object} attributes
 * @param {...(Node|String)} children
 * @returns {HTMLElement}
 */
const el = (tag, attributes = {}, ...children) => {
    const node = document.createElement(tag);
    Object.entries(attributes).forEach(([name, attribute]) => {
        if (name === 'class') {
            node.className = attribute;
        } else if (name === 'text') {
            node.textContent = attribute;
        } else if (attribute !== false && attribute !== null && attribute !== undefined) {
            node.setAttribute(name, attribute === true ? '' : attribute);
        }
    });
    node.append(...children);
    return node;
};

/**
 * Whether a value is a node (an object with a type).
 *
 * @param {*} value
 * @returns {Boolean}
 */
const isNode = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);

/**
 * The value of a property as a list.
 *
 * @param {*} value
 * @returns {Array}
 */
const toList = (value) => {
    if (value === undefined || value === null) {
        return [];
    }
    return Array.isArray(value) ? value : [value];
};

/**
 * Remove what is empty, a node that has only its type is empty. A list of one value becomes the value.
 *
 * @param {*} value
 * @returns {*} undefined when nothing is left
 */
const prune = (value) => {
    if (Array.isArray(value)) {
        const list = value.map(prune).filter((item) => item !== undefined);
        if (!list.length) {
            return undefined;
        }
        return list.length === 1 ? list[0] : list;
    }
    if (isNode(value)) {
        const result = {};
        Object.entries(value).forEach(([key, item]) => {
            const pruned = prune(item);
            if (pruned !== undefined) {
                result[key] = pruned;
            }
        });
        return Object.keys(result).length > (result['@type'] ? 1 : 0) ? result : undefined;
    }
    return value === '' || value === null || value === undefined ? undefined : value;
};

/**
 * A readable name of a property: datePublished => Date published.
 *
 * @param {String} name
 * @returns {String}
 */
const humanise = (name) => {
    const words = name.replace(/([a-z0-9])([A-Z])/g, '$1 $2').replace(/([A-Z]+)([A-Z][a-z])/g, '$1 $2');
    return words.charAt(0).toUpperCase() + words.slice(1).toLowerCase().replace(/\b(url|id|faq|howto)\b/g, (match) =>
        match.toUpperCase());
};

/**
 * Wrap the vocabulary with what the editor asks of it.
 *
 * @param {Object} catalogue types, props, enums and google
 * @returns {Object}
 */
const model = (catalogue) => {
    const lineages = {};
    const lineage = (type) => {
        if (!lineages[type]) {
            const found = [];
            const queue = [type];
            while (queue.length) {
                const current = queue.shift();
                if (!found.includes(current) && catalogue.types[current]) {
                    found.push(current);
                    queue.push(...catalogue.types[current].p);
                }
            }
            lineages[type] = found;
        }
        return lineages[type];
    };
    const propertiesCache = {};
    const properties = (type) => {
        if (!propertiesCache[type]) {
            const list = new Set();
            lineage(type).forEach((name) => catalogue.types[name].f.forEach((property) => list.add(property)));
            propertiesCache[type] = [...list];
        }
        return propertiesCache[type];
    };
    const requirements = (type) => {
        const found = lineage(type).find((name) => catalogue.google[name]);
        return Object.assign({required: [], any: [], recommended: []}, found ? catalogue.google[found] : {});
    };
    const ranges = (property) => (catalogue.props[property] || {r: []}).r;
    const nodeTypes = (property) => ranges(property).filter((range) => catalogue.types[range]);
    const options = (property) => ranges(property).reduce((all, range) => all.concat(catalogue.enums[range] || []), []);
    const kind = (property) => {
        const list = ranges(property);
        if (options(property).length) {
            return 'enum';
        }
        const text = list.includes('Text');
        const order = [['DateTime', 'datetime'], ['Date', 'date'], ['Time', 'time'], ['Boolean', 'boolean'],
            ['Integer', 'number'], ['Number', 'number'], ['Float', 'number'], ['URL', 'url']];
        const found = order.find(([range]) => list.includes(range));
        if (found && !text) {
            return found[1];
        }
        if (text) {
            return ['description', 'text', 'articleBody', 'reviewBody', 'abstract'].includes(property) ? 'textarea' : 'text';
        }
        return '';
    };
    const descendantsCache = {};
    const candidates = (property) => {
        if (!descendantsCache[property]) {
            const roots = nodeTypes(property);
            descendantsCache[property] = Object.keys(catalogue.types).filter((type) =>
                lineage(type).some((name) => roots.includes(name))).sort();
        }
        return descendantsCache[property];
    };
    const missing = (node) => {
        const requirement = requirements(node['@type']);
        const empty = (property) => prune(node[property]) === undefined;
        return requirement.required.filter(empty).concat(requirement.any.filter((group) => group.every(empty))
            .map((group) => group.join('|')));
    };
    return {lineage, properties, requirements, ranges, nodeTypes, options, kind, candidates, missing};
};

/**
 * The vocabulary, from the session storage or the server.
 *
 * @returns {Promise<Object>}
 */
const loadCatalogue = async() => {
    try {
        const stored = window.sessionStorage.getItem(CACHE_KEY);
        if (stored) {
            return JSON.parse(stored);
        }
    } catch (e) {
        // No storage: ask the server.
    }
    const response = await Ajax.call([{methodname: 'theme_seo_get_schema_catalogue', args: {}}])[0];
    try {
        window.sessionStorage.setItem(CACHE_KEY, response.json);
    } catch (e) {
        // The vocabulary is big, a full storage is not a problem.
    }
    return JSON.parse(response.json);
};

/**
 * The main node of the generated markup of the page.
 *
 * @param {String} generated the json of the generated markup
 * @returns {Object|null}
 */
const mainNodeOf = (generated) => {
    try {
        const data = JSON.parse(generated);
        const nodes = Array.isArray(data) ? data : (data['@graph'] || [data]);
        const first = (type) => (Array.isArray(type) ? type[0] : type);
        const main = nodes.find((node) => isNode(node) && !HELPERS.includes(first(node['@type'])));
        return main ? Object.assign({}, main, {'@type': first(main['@type'])}) : null;
    } catch (e) {
        return null;
    }
};

/**
 * Create the editor.
 *
 * @param {HTMLElement} root the region of the editor
 * @param {HTMLFormElement} form
 * @param {Object<String,String>} strings
 * @param {Object} catalogue
 * @returns {void}
 */
const build = (root, form, strings, catalogue) => {
    const m = model(catalogue);
    const hidden = form.elements.schema_data;
    const json = form.elements.schema_markup;
    let state = {nodes: [], sources: [], main: {}};
    try {
        const stored = JSON.parse(hidden.value || '{}');
        state = {nodes: stored.nodes || [], sources: stored.sources || [], main: stored.main || {}};
    } catch (e) {
        // A value that is not JSON starts empty.
    }
    const generated = root.dataset.generated || '';
    const original = mainNodeOf(generated);
    // The generated main node with the changes saved before: what the form edits.
    let working = null;
    const rebuildWorking = () => {
        working = original ? JSON.parse(JSON.stringify(original)) : null;
        if (working) {
            Object.entries(state.main).forEach(([property, value]) => {
                if (value === null) {
                    delete working[property];
                } else {
                    working[property] = value;
                }
            });
        }
    };
    rebuildWorking();
    const clone = (value) => JSON.parse(JSON.stringify(value));
    const firstType = (node) => (Array.isArray(node['@type']) ? node['@type'][0] : node['@type']);

    // The nodes the page generates, without what the form changes.
    const generatedNodes = () => {
        try {
            const data = JSON.parse(generated);
            return (Array.isArray(data) ? data : (data['@graph'] || [data])).filter(isNode).map(clone);
        } catch (e) {
            return [];
        }
    };
    const mainIndex = (list) => list.findIndex((node) => !HELPERS.includes(firstType(node)));
    const citations = () => state.sources.filter((source) => source.url).map((source) => ({
        '@type': 'CreativeWork', 'name': source.title || source.url, 'url': source.url,
    }));
    // The main node as it is generated, with the sources as its citations: the base the changes are measured from.
    const baseline = () => {
        const list = generatedNodes();
        const index = mainIndex(list);
        if (index >= 0 && citations().length && !list[index].citation) {
            list[index].citation = citations();
        }
        return list;
    };

    // The markup the page will have: the generated nodes with the changes of the form, and the nodes it adds.
    const compose = () => {
        const list = baseline();
        const index = mainIndex(list);
        if (index >= 0) {
            Object.entries(state.main).forEach(([property, value]) => {
                if (value === null) {
                    delete list[index][property];
                } else {
                    list[index][property] = value;
                }
            });
        }
        const added = prune(state.nodes);
        return {'@context': 'https://schema.org', '@graph': list.concat(added ? [].concat(added) : [])};
    };

    // The other way: the nodes and changes a JSON markup stands for.
    const decompose = (data) => {
        const list = Array.isArray(data) ? data : (data['@graph'] || [data]);
        const base = baseline();
        const baseMain = base[mainIndex(base)];
        const nodes = [];
        const main = {};
        let mainUsed = false;
        list.filter(isNode).forEach((item) => {
            const node = clone(item);
            delete node['@context'];
            if (baseMain && !mainUsed && firstType(node) === firstType(baseMain)) {
                mainUsed = true;
                new Set([...Object.keys(baseMain), ...Object.keys(node)]).forEach((property) => {
                    if (property.startsWith('@')) {
                        return;
                    }
                    if (JSON.stringify(baseMain[property]) !== JSON.stringify(node[property])) {
                        main[property] = node[property] === undefined ? null : node[property];
                    }
                });
            } else if (!base.some((generatedNode) => JSON.stringify(generatedNode) === JSON.stringify(node))) {
                nodes.push(node);
            }
        });
        return {nodes, main};
    };
    const jsonError = el('div', {'class': 'text-danger small', role: 'alert', 'data-region': 'se-json-error'});
    let counter = 0;
    const id = (name) => `theme-seo-se-${name}-${++counter}`;
    let refreshers = [];

    const mainChanges = () => {
        const changes = {};
        if (!original) {
            return changes;
        }
        const keep = prune(working) || {};
        new Set([...Object.keys(original), ...Object.keys(keep)]).forEach((property) => {
            if (property.startsWith('@')) {
                return;
            }
            const before = JSON.stringify(prune(original[property]));
            const after = JSON.stringify(keep[property]);
            if (before !== after) {
                changes[property] = keep[property] === undefined ? null : keep[property];
            }
        });
        return changes;
    };

    const save = (fromJson = false) => {
        const data = {};
        const nodes = prune(state.nodes);
        if (nodes) {
            data.nodes = [].concat(nodes);
        }
        const sources = state.sources.filter((source) => source.url);
        if (sources.length) {
            data.sources = sources;
        }
        state.main = mainChanges();
        if (Object.keys(state.main).length) {
            data.main = state.main;
        }
        hidden.value = Object.keys(data).length ? JSON.stringify(data) : '';
        if (json && !fromJson) {
            // The JSON shows the markup the fields make, whatever it held.
            json.value = JSON.stringify(compose(), null, 2);
            jsonError.textContent = '';
        }
        refreshers.forEach((refresh) => refresh());
        form.dispatchEvent(new CustomEvent('theme-seo:schema-changed', {bubbles: true}));
    };

    const typeSelect = (types, extra = []) => {
        const select = el('select', {id: id('type'), 'class': 'form-select', 'aria-label': strings.se_addtype},
            el('option', {value: '', text: strings.se_choose}));
        const common = types.filter((type) => COMMON.includes(type) || extra.includes(type));
        const group = (label, list) => {
            if (list.length) {
                select.append(el('optgroup', {label}, ...list.map((type) => el('option', {
                    value: type, text: type, title: (catalogue.types[type] || {}).c || '',
                }))));
            }
        };
        group(strings.se_common, common.sort((a, b) => (COMMON.indexOf(a) + 1 || 99) - (COMMON.indexOf(b) + 1 || 99)));
        group(strings.se_alltypes, types.filter((type) => !common.includes(type)));
        return select;
    };

    // One value of a property that is not a node.
    const primitiveInput = (kind, property, value, onInput) => {
        const inputId = id(property);
        let input;
        switch (kind) {
            case 'textarea':
                input = el('textarea', {id: inputId, 'class': 'form-control', rows: 3});
                input.value = value === undefined ? '' : String(value);
                break;
            case 'enum': {
                input = el('select', {id: inputId, 'class': 'form-select'}, el('option', {value: ''}, ''));
                m.options(property).forEach((option) => input.append(el('option', {value: option, text: humanise(option)})));
                const shown = typeof value === 'string' ? value.replace(SCHEMA, '') : '';
                input.value = m.options(property).includes(shown) ? shown : '';
                break;
            }
            case 'boolean':
                input = el('select', {id: inputId, 'class': 'form-select'}, el('option', {value: ''}, ''),
                    el('option', {value: 'true', text: strings.se_yes}), el('option', {value: 'false', text: strings.se_no}));
                input.value = typeof value === 'boolean' ? String(value) : '';
                break;
            default: {
                const types = {url: 'url', date: 'date', datetime: 'datetime-local', time: 'time', number: 'number'};
                input = el('input', {id: inputId, 'class': 'form-control', type: types[kind] || 'text',
                    dir: ['url', 'number'].includes(kind) ? 'ltr' : false, step: kind === 'number' ? 'any' : false});
                let shown = value === undefined ? '' : String(value);
                if (kind === 'datetime') {
                    // A calendar input holds YYYY-MM-DDTHH:MM, the zone and the seconds are not shown.
                    shown = shown.replace(' ', 'T').replace(/(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/, '').slice(0, 16);
                }
                input.value = shown;
            }
        }
        input.addEventListener('input', () => {
            let newValue = input.value.trim();
            if (kind === 'number' && newValue !== '') {
                newValue = Number(newValue);
            } else if (kind === 'boolean' && newValue !== '') {
                newValue = newValue === 'true';
            } else if (kind === 'enum' && newValue !== '') {
                newValue = SCHEMA + newValue;
            }
            onInput(newValue);
        });
        return input;
    };

    // The row of a property: its values, plain or nodes, and the buttons to add more.
    const propertyRow = (node, property, mark, depth) => {
        const kind = m.kind(property);
        const types = m.nodeTypes(property);
        const row = el('div', {'class': 'mb-3', 'data-property': property});
        const caption = el('div', {'class': 'form-label mb-1'}, el('strong', {text: humanise(property)}));
        if (mark === 'required') {
            caption.append(el('span', {'class': 'badge bg-danger ms-2', text: strings.se_required}));
        } else if (mark === 'any') {
            caption.append(el('span', {'class': 'badge bg-warning text-dark ms-2', text: strings.se_oneof}));
        } else if (mark === 'recommended') {
            caption.append(el('span', {'class': 'badge bg-info text-dark ms-2', text: strings.se_recommended}));
        }
        const help = ((catalogue.props[property] || {}).c || '');
        const list = el('div');
        row.append(caption, list);
        if (help) {
            row.append(el('div', {'class': 'form-text', text: help}));
        }

        const values = () => {
            if (!Array.isArray(node[property])) {
                node[property] = toList(node[property]);
            }
            return node[property];
        };
        const draw = () => {
            list.replaceChildren();
            const items = values();
            const hasPlain = items.some((item) => !isNode(item));
            if (kind && !hasPlain && (!items.length || !types.length)) {
                items.push('');
            }
            items.forEach((item, index) => {
                if (isNode(item) && !item['@type']) {
                    // A reference to another node of the markup, like {"@id": "..."}: kept as it is.
                    list.append(el('code', {'class': 'd-block small mb-1', dir: 'ltr', text: JSON.stringify(item)}));
                    return;
                }
                if (isNode(item)) {
                    list.append(nodeCard(item, {
                        remove: () => {
                            items.splice(index, 1);
                            draw();
                            save();
                        },
                    }, depth + 1));
                    return;
                }
                const input = primitiveInput(kind || 'text', property, item, (newValue) => {
                    items[index] = newValue;
                    save();
                });
                const remove = el('button', {type: 'button', 'class': 'btn btn-outline-danger', 'aria-label': strings.se_remove,
                    'data-action': 'se-remove-value'}, '×');
                remove.addEventListener('click', () => {
                    items.splice(index, 1);
                    draw();
                    save();
                });
                list.append(el('div', {'class': 'input-group mb-1'}, input, remove));
            });
            const buttons = el('div', {'class': 'd-flex flex-wrap gap-2 align-items-center mt-1'});
            if (kind) {
                const more = el('button', {type: 'button', 'class': 'btn btn-sm btn-outline-secondary',
                    'data-action': 'se-add-value'}, strings.se_addvalue);
                more.addEventListener('click', () => {
                    values().push('');
                    draw();
                    const inputs = list.querySelectorAll('input, select, textarea');
                    if (inputs.length) {
                        inputs[inputs.length - 1].focus();
                    }
                });
                buttons.append(more);
            }
            if (types.length && depth < 6) {
                const select = typeSelect(m.candidates(property), types);
                select.classList.add('form-select-sm');
                select.style.maxWidth = '16rem';
                const add = el('button', {
                    type: 'button', 'class': 'btn btn-sm btn-outline-primary', 'data-action': 'se-add-nested',
                }, strings.se_addnode);
                add.addEventListener('click', () => {
                    if (!select.value) {
                        select.focus();
                        return;
                    }
                    const current = values();
                    if (current.length === 1 && current[0] === '') {
                        current.length = 0;
                    }
                    current.push({'@type': select.value});
                    draw();
                    save();
                });
                buttons.append(select, add);
            }
            list.append(buttons);
        };
        draw();
        return row;
    };

    // The card of a node: the properties Google asks for first, the others on demand.
    const nodeCard = (node, options, depth = 0) => {
        const type = node['@type'];
        const card = el('div', {'class': `card mb-3${depth ? ' bg-body-tertiary' : ''}`, 'data-region': 'se-node',
            'data-type': type});
        const head = el('div', {'class': 'card-header d-flex justify-content-between align-items-center py-2'},
            el('strong', {text: type}));
        if (options.remove) {
            const remove = el('button', {type: 'button', 'class': 'btn btn-sm btn-outline-danger', 'data-action': 'se-remove-node'},
                strings.se_remove);
            remove.addEventListener('click', options.remove);
            head.append(remove);
        }
        const body = el('div', {'class': 'card-body'});
        const note = el('p', {'class': 'small text-body-secondary', text: (catalogue.types[type] || {}).c || ''});
        const alert = el('div', {
            'class': 'alert alert-warning py-1 px-2 small d-none', role: 'status', 'data-region': 'se-missing',
        });
        const fields = el('div');
        const extra = new Set();
        const available = m.properties(type);
        const requirement = m.requirements(type);

        const drawFields = () => {
            fields.replaceChildren();
            const shown = [];
            const add = (property, mark) => {
                if (available.includes(property) && !shown.includes(property)) {
                    shown.push(property);
                    fields.append(propertyRow(node, property, mark, depth));
                }
            };
            requirement.required.forEach((property) => add(property, 'required'));
            requirement.any.forEach((group) => group.forEach((property) => add(property, 'any')));
            requirement.recommended.forEach((property) => add(property, 'recommended'));
            Object.keys(node).concat([...extra]).forEach((property) => {
                if (property !== '@type') {
                    add(property, '');
                }
            });
            const rest = available.filter((property) => !shown.includes(property)).sort();
            if (rest.length) {
                const select = el('select', {id: id('property'), 'class': 'form-select form-select-sm',
                    'aria-label': strings.se_addproperty, style: 'max-width: 20rem;'},
                el('option', {value: '', text: strings.se_addproperty}));
                rest.forEach((property) => select.append(el('option', {
                    value: property, text: humanise(property), title: (catalogue.props[property] || {}).c || '',
                })));
                select.addEventListener('change', () => {
                    if (select.value) {
                        const chosen = select.value;
                        extra.add(chosen);
                        drawFields();
                        const row = fields.querySelector(`[data-property="${chosen}"]`);
                        const input = row ? row.querySelector('input, select, textarea') : null;
                        if (input) {
                            input.focus();
                        }
                    }
                });
                fields.append(select);
            }
        };
        drawFields();

        const refresh = () => {
            const need = m.missing(node);
            alert.classList.toggle('d-none', need.length === 0);
            alert.textContent = need.length
                ? `${strings.se_needed} ${need.map((property) => property.split('|').map(humanise).join(' / ')).join(', ')}`
                : '';
        };
        refreshers.push(refresh);
        refresh();
        body.append(note, alert, fields);
        card.append(head, body);
        return card;
    };

    const entries = el('div', {'data-region': 'se-entries'});

    const sourcesBlock = () => {
        const block = el('div', {'class': 'mb-3', 'data-region': 'se-sources'},
            el('h3', {'class': 'h6', text: strings.se_sources}),
            el('p', {'class': 'small text-body-secondary', text: strings.se_sourceshelp}));
        state.sources.forEach((source, index) => {
            const title = el('input', {id: id('source-title'), 'class': 'form-control', type: 'text',
                placeholder: strings.sf_sourcetitle, 'aria-label': strings.sf_sourcetitle});
            const url = el('input', {id: id('source-url'), 'class': 'form-control', type: 'url', dir: 'ltr',
                placeholder: 'https://', 'aria-label': strings.sf_sourceurl});
            title.value = source.title || '';
            url.value = source.url || '';
            const change = () => {
                source.title = title.value.trim();
                source.url = url.value.trim();
                save();
            };
            title.addEventListener('input', change);
            url.addEventListener('input', change);
            const remove = el('button', {type: 'button', 'class': 'btn btn-outline-danger', 'data-action': 'se-remove-source',
                'aria-label': strings.se_remove}, '×');
            remove.addEventListener('click', () => {
                state.sources.splice(index, 1);
                draw();
                save();
            });
            block.append(el('div', {'class': 'input-group mb-2', 'data-region': 'se-source'}, title, url, remove));
        });
        const add = el('button', {type: 'button', 'class': 'btn btn-sm btn-outline-secondary', 'data-action': 'se-add-source'},
            strings.se_addsource);
        add.addEventListener('click', () => {
            state.sources.push({title: '', url: ''});
            draw();
            const inputs = root.querySelectorAll('[data-region="se-source"] input[type="text"]');
            if (inputs.length) {
                inputs[inputs.length - 1].focus();
            }
        });
        block.append(add);
        return block;
    };

    const mainBlock = () => {
        const block = el('div', {'class': 'mb-4', 'data-region': 'se-main'},
            el('h3', {'class': 'h6', text: strings.se_mainheading}));
        if (!working) {
            block.append(el('p', {'class': 'small text-body-secondary', text: strings.se_nomain}));
            return block;
        }
        block.append(el('p', {'class': 'small text-body-secondary', text: strings.se_mainhelp}), nodeCard(working, {}));
        return block;
    };

    const nodeTypeList = Object.keys(catalogue.types).sort();

    /**
     * Show the main node, the added nodes and the sources.
     */
    function draw() {
        refreshers = [];
        entries.replaceChildren();
        entries.append(mainBlock());
        const added = el('div', {'data-region': 'se-added'});
        if (!state.nodes.length) {
            added.append(el('p', {'class': 'text-body-secondary', text: strings.se_empty}));
        }
        state.nodes.forEach((node, index) => added.append(nodeCard(node, {
            remove: () => {
                state.nodes.splice(index, 1);
                draw();
                save();
            },
        })));
        entries.append(added, sourcesBlock());
    }

    // The advanced editor: the JSON of the whole markup.
    const advancedFieldset = form.querySelector('#id_advancedheader');
    const jsonTools = el('div', {'class': 'd-flex flex-wrap gap-2 mb-2'});
    const toolbarNode = (() => {
        const select = typeSelect(nodeTypeList);
        const add = el('button', {
            type: 'button', 'class': 'btn btn-outline-primary', 'data-action': 'se-add-node',
        }, strings.se_add);
        add.addEventListener('click', () => {
            if (!select.value) {
                select.focus();
                return;
            }
            state.nodes.push({'@type': select.value});
            draw();
            save();
            const cards = entries.querySelectorAll('[data-region="se-added"] > [data-region="se-node"]');
            const input = cards.length ? cards[cards.length - 1].querySelector('input, textarea, select') : null;
            if (input) {
                input.focus();
            }
        });
        const advanced = el('button', {type: 'button', 'class': 'btn btn-link ms-auto', 'data-action': 'se-advanced',
            'aria-expanded': 'false'}, strings.se_advanced);
        advanced.addEventListener('click', () => setAdvanced(advanced.getAttribute('aria-expanded') !== 'true'));
        return el('div', {'class': 'd-flex flex-wrap gap-2 align-items-center mb-3'},
            el('div', {'class': 'input-group', style: 'max-width: 30rem;'}, select, add), advanced);
    })();

    /**
     * Show or hide the JSON field of the advanced users.
     *
     * @param {Boolean} show
     */
    function setAdvanced(show) {
        if (advancedFieldset) {
            advancedFieldset.classList.toggle('d-none', !show);
        }
        const button = toolbarNode.querySelector('[data-action="se-advanced"]');
        button.setAttribute('aria-expanded', show ? 'true' : 'false');
        button.textContent = show ? strings.se_hideadvanced : strings.se_advanced;
        if (show && json) {
            json.focus();
        }
    }

    if (json) {
        // The JSON is the same markup as the fields: editing one rewrites the other.
        json.dataset.synced = '1';
        form.append(el('input', {type: 'hidden', name: 'schema_synced', value: '1'}));
        const reset = el('button', {type: 'button', 'class': 'btn btn-sm btn-outline-secondary', 'data-action': 'se-use-automatic'},
            strings.se_useautomatic);
        reset.addEventListener('click', () => {
            state.nodes = [];
            state.main = {};
            rebuildWorking();
            draw();
            save();
        });
        jsonTools.append(reset);
        json.parentNode.prepend(jsonTools);
        json.parentNode.append(jsonError);
        let timer = null;
        json.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => {
                try {
                    const text = json.value.trim();
                    const changes = text === '' ? {nodes: [], main: {}} : decompose(JSON.parse(text));
                    state.nodes = changes.nodes;
                    state.main = changes.main;
                    rebuildWorking();
                    draw();
                    save(true);
                    jsonError.textContent = '';
                } catch (error) {
                    // The fields keep the last valid markup until the JSON is valid again.
                    jsonError.textContent = `${error.message} ${strings.se_jsonkeep}`;
                }
            }, 400);
        });
        // The markup saved as JSON before the fields could edit it becomes entries of the fields.
        if (json.value.trim() !== '') {
            try {
                const changes = decompose(JSON.parse(json.value));
                state.nodes = changes.nodes;
                state.main = changes.main;
                rebuildWorking();
            } catch (error) {
                jsonError.textContent = error.message;
            }
        }
    }
    root.replaceChildren(el('p', {'class': 'small text-body-secondary', text: strings.se_intro}), toolbarNode, entries);
    draw();
    if (json) {
        save();
    }
    // The JSON field is for advanced users: it stays hidden until they ask for it.
    setAdvanced(false);
};

/**
 * Start the editor.
 *
 * @param {Object} config selector of the region of the editor
 */
export const init = async(config) => {
    const root = document.querySelector(config.selector);
    const form = root ? root.closest('form') : null;
    if (!root || !form || !form.elements.schema_data) {
        return;
    }
    const values = await getStrings(STRINGS.map((key) => ({key, component: 'theme_seo'})));
    const strings = {};
    STRINGS.forEach((key, index) => {
        strings[key] = values[index];
    });
    root.textContent = strings.se_loading;
    try {
        build(root, form, strings, await loadCatalogue());
    } catch (error) {
        root.textContent = strings.se_loadfailed;
        displayException(error);
    }
};
