// Facilities Database Display - Drop-in JavaScript
// Usage: Include this file and call displayFacilities(jsonData, containerId)

(function() {

const getRestBase = () => {
    const configured = (window.ttiIndexConfig && typeof window.ttiIndexConfig.restUrl === 'string')
        ? window.ttiIndexConfig.restUrl.trim()
        : '';
    if (configured) return configured.endsWith('/') ? configured : configured + '/';
    return '/wp-json/kop/v1/';
};

// The FileBird folder list normalized once (the loose matching below used to
// re-run its regexes over every folder for every facility, tens of seconds
// on the full directory), with each looked-up name's result cached. Keyed on
// the array, so a reloaded folder list builds a fresh index.
const folderMatchIndexes = new WeakMap();
const getFolderMatchIndex = (folders, isPlace) => {
    let index = folderMatchIndexes.get(folders);
    if (index) return index;
    const normalize = s => s.replace(/[^\w\s]/g, '').trim();
    const byId = {};
    folders.forEach(f => { if (f) byId[String(f.id)] = f; });
    // Folders whose name several states' programs share (Lakeside Academy) are only reached by a record's explicit documentFolderId.
    const entries = folders.filter(f => f && f.name && !f.shared_name).map(f => {
        const lower = String(f.name).toLowerCase();
        return { folder: f, lower: lower.trim(), norm: normalize(lower), place: isPlace(f.name), parentId: String(f.parent || '0') };
    });
    const normById = {};
    entries.forEach(e => { normById[String(e.folder.id)] = e.norm; });
    entries.forEach(e => {
        e.pathWords = null;
        if (e.place || e.parentId === '0') return;
        const parent = byId[e.parentId];
        if (!parent || !parent.name) return;
        const parentNorm = normById[e.parentId] !== undefined ? normById[e.parentId] : normalize(String(parent.name).toLowerCase());
        const words = (parentNorm + ' ' + e.norm).split(/\s+/).filter(w => w.length > 2);
        if (words.length >= 2) e.pathWords = words;
    });
    const sharedNorms = new Set(folders.filter(f => f && f.name && f.shared_name).map(f => normalize(String(f.name).toLowerCase())));
    index = { entries, sharedNorms, results: new Map() };
    folderMatchIndexes.set(folders, index);
    return index;
};

// Same order as before: exact name, normalized name, folder contains name,
// name contains folder, then parent + child path words.
const matchFolderByName = (folders, name, isPlace) => {
    const index = getFolderMatchIndex(folders, isPlace);
    if (index.results.has(name)) return index.results.get(name);
    const normName = name.replace(/[^\w\s]/g, '').trim();
    // A shared name never loose-matches a longer folder ("Lakeside Academy of Kansas").
    if (index.sharedNorms.has(normName)) {
        index.results.set(name, null);
        return null;
    }
    const entries = index.entries;
    let hit = entries.find(e => e.lower === name)
        || entries.find(e => e.norm === normName)
        || (normName.length > 6 ? entries.find(e => !e.place && e.norm.includes(normName)) : null)
        || entries.find(e => !e.place && e.norm.length > 6 && normName.includes(e.norm))
        || entries.find(e => e.pathWords && e.pathWords.every(word => normName.includes(word)));
    const match = hit ? hit.folder : null;
    index.results.set(name, match);
    return match;
};

// Drop folders that hold no live documents anywhere in their subtree, so a
// name match never produces a button that opens onto an empty library. The
// kop/v1/folders endpoint attaches the `files` count; a list without it
// (older responses) is left alone. File scope: the folder fetch below runs
// outside displayFacilities().
const dropEmptyFolders = folders => Array.isArray(folders)
    ? folders.filter(folder => !(folder && typeof folder.files === 'number' && folder.files <= 0))
    : folders;

const escapeHtmlValue = value => {
    if (value === null || value === undefined) return '';
    const text = typeof value === 'string' ? value : String(value);
    if (!text) return '';
    return text.replace(/[&<>\"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '\"': '&quot;',
        "'": '&#39;'
    }[char] || char));
};

// Names on the sitewide list keep their capitals (js/proper-names.js).
const toTitleCase = value => {
    const t = toTitleCaseRaw(value);
    return typeof kopProperNames === 'function' ? kopProperNames(t) : t;
};

const toTitleCaseRaw = value => {
    if (value === null || value === undefined) return '';
    const text = typeof value === 'string' ? value : String(value);
    if (!text) return '';
    return text.split(/\s+/).map(word => {
        if (!word) return word;
        if (/^[A-Z0-9]{2,}$/.test(word)) return word;
        const lower = word.toLowerCase();
        return lower.charAt(0).toUpperCase() + lower.slice(1);
    }).join(' ');
};


const linkPreviewCache = new Map();
const linkPreviewInflight = new Map();
const urlRegex = /\bhttps?:\/\/[^\s<]+/gi;

const trimTrailingUrlPunct = url => url.replace(/[),.;!?]+$/g, '');

const extractUrlsFromText = text => {
    if (typeof text !== 'string') return [];
    const matches = text.match(urlRegex);
    if (!matches) return [];
    const unique = new Set();
    matches.forEach(match => {
        const cleaned = trimTrailingUrlPunct(match);
        if (cleaned) unique.add(cleaned);
    });
    return Array.from(unique);
};

const renderLinkPreviewCard = url => {
    const safeUrl = escapeHtmlValue(url);
    const domain = url.replace(/^https?:\/\//i, '').split('/')[0];
    const safeDomain = escapeHtmlValue(domain || url);
    return `
        <a class="field-note-link-card" data-url="${safeUrl}" href="${safeUrl}" target="_blank" rel="noopener">
            <span class="field-note-link-thumb"><span class="field-note-link-placeholder">Loading...</span></span>
            <span class="field-note-link-body">
                <span class="field-note-link-title">${safeDomain}</span>
                <span class="field-note-link-domain">${safeDomain}</span>
            </span>
        </a>
    `;
};

// Sort/filter metadata stamped on operator sections and facility cards for
// the #sortBy dropdown (see handleSort and filterFacilities). See
// facilityHasViolationsFlag for the violations signal; the report count is
// inspection_stats.report_count (inspection_reports rows attached by
// kop_attach_inspection_stats_to_projects in inc/database.php).
function facilityHasViolationsFlag(facility) {
    if (!facility) return false;
    // Legacy resources.hasViolations flag (older exports), or any inspection
    // report on file, or a licensing action recorded against the facility.
    const resources = facility.resources || {};
    if (resources.hasViolations === true) return true;
    const stats = facility.inspection_stats;
    if (stats && typeof stats === 'object') {
        if ((Number(stats.report_count) || 0) > 0) return true;
        if (String(stats.licensing_action || '').trim()) return true;
    }
    return false;
}

function facilityInspectionReportCount(facility) {
    const stats = facility && facility.inspection_stats;
    return (stats && typeof stats === 'object') ? (Number(stats.report_count) || 0) : 0;
}

// One entry per company section, filled by displayFacilities (see there).
let directorySections = [];

// A company's contents are built from its full record the first time its
// section is opened; the list itself only holds the closed headers. Resolves
// once the cards are in the section.
function ensureOperatorBody(section) {
    const entry = directorySections[Number(section.dataset.section)];
    if (!entry) return Promise.resolve();
    if (entry.body) return entry.body;

    const old = section.querySelector(':scope > .operator-body-status');
    if (old) old.remove();
    const status = document.createElement('p');
    status.className = 'operator-body-status';
    status.setAttribute('role', 'status');
    status.textContent = 'Loading facilities...';
    section.appendChild(status);

    entry.body = window.kopDirectoryDetail([entry.key]).then(projects => {
        const project = entry.key && projects ? projects[entry.key] : null;
        const group = (project && entry.toGroup(project)) || entry.group;
        const html = entry.renderBody(group) || '';
        status.remove();
        section.insertAdjacentHTML('beforeend', html);
        attachDocumentButtons(section);
        // The search, status and violations filters apply to the new cards.
        filterFacilities();
    }).catch(error => {
        entry.body = null;
        console.error('Facilities script: could not load', entry.key, error);
        status.textContent = 'Could not load these facilities. Close and reopen to try again.';
        throw error;
    });
    return entry.body;
}

function displayFacilities(facilitiesData, containerId) {
    const container = document.getElementById(containerId);
    if (!container) {
        console.warn('Facilities display skipped - container not found:', containerId);
        return;
    }

    // js/shared/facility-resources.js, enqueued as a dependency. The no-op
    // fallback keeps the index rendering if that script fails to load.
    const resourceUi = (window.KOP && window.KOP.resources) || {
        renderSummary: () => '',
        renderChecklist: () => ''
    };

    // --- Helper Functions ---

    const toArray = value => Array.isArray(value) ? value : [];

    const cleanText = value => {
        if (typeof value === 'string') return value.trim();
        if (typeof value === 'number') return String(value);
        return '';
    };

    // Robust check for empty/placeholder values
    const isValueEmpty = (value) => {
        if (value === null || value === undefined) return true;

        if (typeof value === 'boolean') return !value; // Hide false values

        if (typeof value === 'string') {
            const lower = value.trim().toLowerCase();
            // Standard empty strings
            if (!lower) return true;

            // Migration bookkeeping lines (inc/facility-store.php) are for the
            // admin form, not readers.
            if (lower.startsWith('migration:')) return true;

            // Explicit placeholder list — only suppress values that are truly meaningless
            // NOTE: "no", "pending", "none reported", "not reported" removed — these are informative
            const placeholders = [
                'none', 'n/a', 'na', 'n.a.', 'n.a',
                'unknown', 'null', 'undefined', 'false', 'empty',
                '-', '--', '—', '–', 'tbd', 'tba', '[]', '{}',
                'not specified', 'not available', 'not applicable',
                'no data', 'no info', 'no information',
                'nil', 'unspecified'
            ];

            // Exact match check
            if (placeholders.includes(lower)) return true;

            // Check for placeholders with trailing punctuation
            // e.g. "None." or "No;"
            const stripped = lower.replace(/[.,;:\-–—]+$/, '');
            if (placeholders.includes(stripped)) return true;

            return false;
        }

        if (typeof value === 'number') return false; // Numbers are valid (even 0)

        if (Array.isArray(value)) {
            return value.length === 0 || value.every(item => isValueEmpty(item));
        }

        if (typeof value === 'object') {
            const keys = Object.keys(value);
            if (keys.length === 0) return true;
            // Recursively check values, but clean them first to ensure whitespace objects are caught
            return keys.every(k => isValueEmpty(value[k]));
        }

        return true;
    };

    // A "Country: United States" row says nothing on a US-focused site (and
    // the header already shows the country when it is anything else), so it
    // never earns a "More details" section of its own.
    const isUsCountryField = (key, value) => {
        if (!key || typeof key !== 'string' || !/(^|\.)country$/i.test(key)) return false;
        if (typeof value !== 'string') return false;
        return /^(us|usa|u\.s\.a?\.?|united states( of america)?)$/i.test(cleanText(value).trim());
    };


    // Folders named for a state or country are filing buckets, not programs.
    // Loose (substring / path-word) matching must never land on one: with the
    // empty per-facility skeleton folders filtered out, "Alabama Baptist
    // Children's Homes" would otherwise fall through to the ALABAMA bucket.
    // Exact-name matches are unaffected.
    const PLACE_FOLDER_NAMES = new Set([
        'alabama', 'alaska', 'arizona', 'arkansas', 'california', 'colorado', 'connecticut',
        'delaware', 'florida', 'georgia', 'hawaii', 'idaho', 'illinois', 'indiana', 'iowa',
        'kansas', 'kentucky', 'louisiana', 'maine', 'maryland', 'massachusetts', 'michigan',
        'minnesota', 'mississippi', 'missouri', 'montana', 'nebraska', 'nevada', 'new hampshire',
        'new jersey', 'new mexico', 'new york', 'north carolina', 'north dakota', 'ohio',
        'oklahoma', 'oregon', 'pennsylvania', 'rhode island', 'south carolina', 'south dakota',
        'tennessee', 'texas', 'utah', 'vermont', 'virginia', 'washington', 'west virginia',
        'wisconsin', 'wyoming', 'district of columbia', 'washington dc', 'puerto rico',
        'united states', 'usa', 'canada', 'mexico', 'united kingdom', 'jamaica', 'costa rica',
        'dominican republic', 'samoa', 'american samoa', 'czech republic', 'international'
    ]);
    const isPlaceFolderName = name => PLACE_FOLDER_NAMES.has(
        cleanText(name).toLowerCase().replace(/[^\w\s]/g, '').replace(/\s+/g, ' ').trim()
    );

    const htmlEscapeMap = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    };

    const escapeHtml = value => {
        const text = cleanText(value);
        return text ? text.replace(/[&<>"']/g, char => htmlEscapeMap[char] || char) : '';
    };

    const escapeAttribute = value => escapeHtml(value);
    // An article's link: the real one first, else its archived copy (js/news-archive-links.js), and the
    // " (archived copy)" link printed after the title when both are known.
    const newsHref = n => {
        const links = typeof window.kopNewsLinks === 'function' ? window.kopNewsLinks(n.article_url, n.archive_url) : null;
        return (links && (links.original || links.archive)) || n.article_url || '';
    };
    const newsArchiveHtml = n => (typeof window.kopNewsArchiveLinkHtml === 'function'
        ? window.kopNewsArchiveLinkHtml(n.article_url, n.archive_url) : '');

    // True when a field's string entries are sentences rather than short
    // labels; those rows span both detail-grid columns.
    const isProseList = items => items.some(item =>
        typeof item === 'string' && !/^https?:\/\//.test(item) && item.length > 80);
    const textCollator = new Intl.Collator(undefined, {
        numeric: true,
        sensitivity: 'base'
    });
    const normalizeTextKey = value => cleanText(value).replace(/\s+/g, ' ').trim().toLocaleLowerCase();
    const compareDisplayText = (a, b) => {
        const textA = cleanText(a);
        const textB = cleanText(b);

        if (!textA && !textB) return 0;
        if (!textA) return 1;
        if (!textB) return -1;

        return textCollator.compare(textA, textB);
    };
    const collectUniqueTexts = (...values) => {
        const seen = new Set();
        const items = [];

        values.forEach(value => {
            const candidates = Array.isArray(value) ? value : [value];
            candidates.forEach(candidate => {
                const text = cleanText(candidate);
                if (!text || isValueEmpty(text)) return;

                const key = normalizeTextKey(text);
                if (!key || seen.has(key)) return;

                seen.add(key);
                items.push(text);
            });
        });

        return items;
    };

    const joinList = values => toArray(values)
        .filter(item => !isValueEmpty(item))
        .map(item => cleanText(item))
        .filter(item => item); // Double check for empty strings

    const formatFieldLabel = (key) => {
        if (!key || typeof key !== 'string') return 'Field';

        const labelOverrides = {
            'accreditations.current': 'Current Accreditations',
            'accreditations.past': 'Past Accreditations'
        };

        if (labelOverrides[key]) {
            return labelOverrides[key];
        }

        // Strip common redundant prefixes
        let cleanKey = key
            .replace(/^(operator|facility|identification|facilityDetails|operatingPeriod|staff|accreditations|locationDetails|location_details)\./i, '')
            .replace(/\./g, ' ');

        return cleanKey
            .replace(/([A-Z])/g, ' $1')
            .replace(/has\s*/gi, '')
            .replace(/\s+/g, ' ')
            .trim()
            .split(' ')
            .map(word => word.charAt(0).toUpperCase() + word.slice(1).toLowerCase())
            .join(' ') || 'Field';
    };

    const getNotesForKey = (fieldNotes, key) => {
        if (!fieldNotes || typeof fieldNotes !== 'object' || !key) return [];
        const notes = fieldNotes[key];
        if (!notes) return [];
        const collected = [];
        const addNote = (text) => {
            if (text && text.trim()) collected.push(text.trim());
        };
        if (Array.isArray(notes)) {
            notes.forEach(note => {
                if (typeof note === 'string') {
                    addNote(note);
                } else if (note && typeof note === 'object' && note.text) {
                    addNote(note.text);
                }
            });
        } else if (typeof notes === 'string') {
            addNote(notes);
        } else if (notes && typeof notes === 'object' && notes.text) {
            addNote(notes.text);
        }
        return collected;
    };

    // Helper to find first non-empty value from a list of keys in an object
    const getValueFromKeys = (obj, keys) => {
        if (!obj || typeof obj !== 'object') return null;
        for (const key of keys) {
            // Support nested keys like 'identification.name'
            if (key.includes('.')) {
                const parts = key.split('.');
                let val = obj;
                for (const part of parts) {
                    val = val && val[part];
                    if (val === undefined || val === null) break;
                }
                if (!isValueEmpty(val)) return typeof val === 'string' ? cleanText(val) : val;
            } else {
                if (!isValueEmpty(obj[key])) return typeof obj[key] === 'string' ? cleanText(obj[key]) : obj[key];
            }
        }
        return null;
    };

    const getFacilityDisplayName = facility => getValueFromKeys(facility, [
        'identification.name', 'identification.currentName',
        'name', 'programName', 'facilityName', 'title',
        'program_name', 'facility_name'
    ]) || '';

    // Under a company, a renamed program goes by the name it had while that
    // company ran it (nameUnderOperator, inc/facility-eras.php); its card says
    // what it is called now.
    // The name people know it by (identification.popularName, inc/facility-store.php), when one is picked:
    // it heads the card and the record's own name moves to "Now known as" / "Also known as".
    const getFacilityPopularName = facility => cleanText(getValueFromKeys(facility, ['identification.popularName', 'popularName']) || '');
    const getFacilityShownName = facility => getFacilityPopularName(facility) || getFacilityDisplayName(facility);
    const getFacilityCardName = facility => cleanText(facility && facility.nameUnderOperator) || getFacilityShownName(facility);
    // A company's popular name (operator.popularName, inc/operator-pages.php kop_operator_popular_name_clean()):
    // only while it is still one of its names (the name it uses now, past names, also known as).
    const getOperatorPopularName = operator => {
        const popular = cleanText(operator && operator.popularName);
        if (!popular) return '';
        const key = popular.toLowerCase();
        const own = [operator.currentName].concat(
            Array.isArray(operator.pastNames) ? operator.pastNames : [],
            Array.isArray(operator.otherNames) ? operator.otherNames : []
        ).map(n => (typeof n === 'string' ? cleanText(n) : '')).find(n => n && n.toLowerCase() === key);
        return own || '';
    };

    const getMergedLocation = (obj) => {
        if (!obj || typeof obj !== 'object') return null;

        // Prefer a full street address assembled from the structured parts. This is
        // more complete than a bare city/state string and lets the broken-out
        // addressParts.*/locationDetails.* fields stay suppressed in "More details"
        // without actually hiding the address from the card.
        const street = getValueFromKeys(obj, ['addressParts.street', 'address_parts.street', 'locationDetails.street', 'location_details.street', 'streetAddress', 'street_address', 'street']);
        const partsCity = getValueFromKeys(obj, ['addressParts.city', 'address_parts.city', 'locationDetails.city', 'location_details.city']);
        const partsState = getValueFromKeys(obj, ['addressParts.state', 'address_parts.state', 'locationDetails.state', 'location_details.state']);
        const zip = getValueFromKeys(obj, ['addressParts.zip', 'address_parts.zip', 'addressParts.zipcode', 'address_parts.zipcode', 'locationDetails.zip', 'location_details.zip', 'postalCode', 'postal_code', 'zip', 'zipcode']);

        // A populated free-text address is the most complete value we have (it
        // typically already includes street + city + state + zip), so it wins over
        // the bare "City, ST" location string. Listing `location` first here used
        // to mask street addresses stored in `address`.
        const fullAddress = getValueFromKeys(obj, ['fullAddress', 'full_address', 'address']);
        const loc = getValueFromKeys(obj, ['location', 'cityState', 'city_state', 'hq_location', 'headquarters']);
        const city = partsCity || getValueFromKeys(obj, ['city', 'locationCity', 'location_city', 'headquartersCity', 'hq_city']);
        const state = partsState || getValueFromKeys(obj, ['state', 'locationState', 'location_state', 'headquartersState', 'hq_state', 'province']);

        // Show the country only when it isn't the US default — that keeps domestic
        // cards clean while still surfacing the country for international facilities.
        const country = getValueFromKeys(obj, ['addressParts.country', 'address_parts.country', 'locationDetails.country', 'location_details.country', 'country']);
        const isUS = country && /^(us|usa|u\.s\.a?|united states( of america)?)$/i.test(cleanText(country).trim());
        const countrySuffix = (country && !isUS) ? cleanText(country) : '';

        if (street) {
            const cityStateZip = [city, [state, zip].filter(Boolean).join(' ').trim()].filter(Boolean).join(', ');
            return [street, cityStateZip, countrySuffix].filter(Boolean).join(', ');
        }
        if (fullAddress) return countrySuffix ? [fullAddress, countrySuffix].filter(Boolean).join(', ') : fullAddress;
        if (loc) return countrySuffix ? [loc, countrySuffix].filter(Boolean).join(', ') : loc;
        if (city && state) return [`${city}, ${state}`, countrySuffix].filter(Boolean).join(', ');
        return [city || state, countrySuffix].filter(Boolean).join(', ') || null;
    };

    const consumeFieldNotesForKeys = (fieldNotes, keys, usedKeys) => {
        if (!fieldNotes || typeof fieldNotes !== 'object') return [];
        const notes = [];

        keys.forEach(key => {
            if (!key || typeof key !== 'string') return;

            let matchedKey = key;
            let matchedNotes = getNotesForKey(fieldNotes, key);

            if (!matchedNotes.length && key.includes('.')) {
                matchedKey = key.split('.').pop();
                matchedNotes = getNotesForKey(fieldNotes, matchedKey);
            }

            if (!matchedNotes.length) return;

            if (usedKeys && matchedKey) usedKeys.add(matchedKey);
            notes.push(...matchedNotes);
        });

        return collectUniqueTexts(notes);
    };

    const renderDetailSection = (title, content, extraClass = '') => {
        if (!content) return '';
        const className = extraClass ? `facility-detail-section ${extraClass}` : 'facility-detail-section';
        return `
            <section class="${className}">
                <h4 class="facility-section-title">${escapeHtml(title)}</h4>
                ${content}
            </section>
        `;
    };

    // Linked lawsuits (attached as linked_lawsuits[] by the server — see
    // kop_attach_linked_lawsuits_to_projects in inc/database.php). Returns the
    // on-card strip and the expanded section; reuses the news strip/list CSS.
    const renderLawsuitBits = (linkedLawsuits, sectionClass = 'facility-lawsuits-section') => {
        const lawsuits = Array.isArray(linkedLawsuits) ? linkedLawsuits : [];
        if (!lawsuits.length) return { strip: '', section: '' };

        // Lawsuit statuses: KOP Tools > Dropdown Lists (window.KOP_CHOICE_LISTS); this copy is the fallback.
        const statusLabels = (function () {
            const list = window.KOP_CHOICE_LISTS && window.KOP_CHOICE_LISTS['lawsuit-statuses'];
            const out = list ? {} : {
                filed: 'Filed', in_progress: 'In progress', settled: 'Settled',
                dismissed: 'Dismissed', ruling: 'Ruling issued', appeal: 'On appeal', closed: 'Closed'
            };
            (list || []).forEach(s => { out[s.value] = s.label; });
            out.unknown = '';
            return out;
        })();
        const fmtDate = value => {
            if (!value) return '';
            const ts = Date.parse(value);
            if (isNaN(ts)) return value;
            return new Date(ts).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
        };
        const metaFor = l => {
            const parts = [];
            if (l.case_number) parts.push(escapeHtml(l.case_number));
            if (l.court) parts.push(escapeHtml(l.court));
            if (l.filing_date) parts.push('Filed ' + escapeHtml(fmtDate(l.filing_date)));
            if (statusLabels[l.status]) parts.push(escapeHtml(statusLabels[l.status]));
            if (l.settlement_amount) parts.push('Settlement: ' + escapeHtml(l.settlement_amount));
            return parts;
        };

        const itemsHtml = lawsuits.map(l => {
            const title = `<span class="facility-news-title">${escapeHtml(l.case_name || '(unnamed case)')}</span>`;
            const meta = metaFor(l);
            const summary = l.summary ? `<div class="facility-lawsuit-summary">${escapeHtml(l.summary)}</div>` : '';
            return `<li class="facility-news-item facility-lawsuit-item">${title}${meta.length ? `<div class="facility-news-meta">${meta.join(' &middot; ')}</div>` : ''}${summary}</li>`;
        }).join('');
        const section = renderDetailSection(
            `Lawsuits (${lawsuits.length})`,
            `<ul class="facility-news-list facility-lawsuit-list">${itemsHtml}</ul>`,
            sectionClass
        );

        const latest = lawsuits[0];
        const latestMeta = metaFor(latest).slice(0, 2);
        const moreCount = lawsuits.length - 1;
        const strip = `<div class="facility-latest-news facility-lawsuit-strip">
                <span class="facility-latest-news-label">Lawsuit</span>
                <span class="facility-latest-news-title">${escapeHtml(latest.case_name || '(unnamed case)')}</span>
                ${latestMeta.length ? `<span class="facility-latest-news-meta">${latestMeta.join(' &middot; ')}</span>` : ''}
                ${moreCount > 0 ? `<span class="facility-latest-news-more">+${moreCount} more below</span>` : ''}
            </div>`;

        return { strip, section };
    };

    // Deaths on record (attached as memorials[] by the server, see
    // kop_attach_memorials_to_projects in inc/database.php). Same strip +
    // section treatment as lawsuits.
    const renderMemorialBits = (memorials, sectionClass = 'facility-memorial-section') => {
        const items = Array.isArray(memorials) ? memorials : [];
        if (!items.length) return { strip: '', section: '' };

        const fmtDate = (value, precision) => {
            if (!value) return '';
            const ts = Date.parse(value);
            if (isNaN(ts)) return value;
            const d = new Date(ts);
            if (precision === 'year') return String(d.getUTCFullYear());
            if (precision === 'unknown') return `around ${d.getUTCFullYear()}`;
            if (precision === 'month') return d.toLocaleDateString(undefined, { year: 'numeric', month: 'long', timeZone: 'UTC' });
            return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' });
        };
        const metaFor = m => {
            const parts = [];
            if (m.age !== null && m.age !== undefined && m.age !== '') parts.push(`Age ${escapeHtml(String(m.age))}`);
            const when = fmtDate(m.date_of_death, m.date_precision);
            if (when) parts.push(escapeHtml(when));
            if (m.location) parts.push(escapeHtml(m.location));
            return parts;
        };

        const itemsHtml = items.map(m => {
            const title = `<span class="facility-news-title">${escapeHtml(m.name || 'Name withheld')}</span>`;
            const meta = metaFor(m);
            const cause = m.cause_of_death ? `<div class="facility-lawsuit-summary">${escapeHtml(m.cause_of_death)}</div>` : '';
            const links = [];
            if (m.source_url) links.push(`<a href="${escapeAttribute(m.source_url)}" target="_blank" rel="noopener">${escapeHtml(m.source_name || 'Source')}</a>`);
            if (m.kop_url) links.push(`<a href="${escapeAttribute(m.kop_url)}">On Kids Over Profits</a>`);
            return `<li class="facility-news-item facility-memorial-item">${title}${meta.length ? `<div class="facility-news-meta">${meta.join(' &middot; ')}</div>` : ''}${cause}${links.length ? `<div class="facility-news-meta">${links.join(' &middot; ')}</div>` : ''}</li>`;
        }).join('');
        const section = renderDetailSection(
            `Deaths on record (${items.length})`,
            `<ul class="facility-news-list facility-memorial-list">${itemsHtml}</ul>`,
            sectionClass
        );

        const latest = items[0];
        const latestMeta = metaFor(latest).slice(0, 2);
        const moreCount = items.length - 1;
        const strip = `<div class="facility-latest-news facility-memorial-strip">
                <span class="facility-latest-news-label">Death on record</span>
                <span class="facility-latest-news-title">${escapeHtml(latest.name || 'Name withheld')}</span>
                ${latestMeta.length ? `<span class="facility-latest-news-meta">${latestMeta.join(' &middot; ')}</span>` : ''}
                ${moreCount > 0 ? `<span class="facility-latest-news-more">+${moreCount} more below</span>` : ''}
            </div>`;

        return { strip, section };
    };

    const renderInlineFieldNotes = (key, fieldNotes, usedKeys) => {
        // Try full key
        let notes = getNotesForKey(fieldNotes, key);
        let matchedKey = key;
        
        // Try leaf key (e.g. 'startYear' from 'operatingPeriod.startYear')
        if (!notes.length && key.includes('.')) {
            const leafKey = key.split('.').pop();
            notes = getNotesForKey(fieldNotes, leafKey);
            if (notes.length) matchedKey = leafKey;
        }
        
        if (!notes.length) return '';
        
        if (usedKeys && matchedKey) usedKeys.add(matchedKey);
        
        const noteText = notes.map(n => escapeHtml(n)).join('; ');
        return `<div class="field-note-inline">${noteText}</div>`;
    };

    const mergeToolkit = window.KOPFacilityMerge;
    if (!mergeToolkit || typeof mergeToolkit.createApi !== 'function') {
        console.error('KOPFacilityMerge helper is missing. Include js/facility-merge.js before js/tti-program-index.js.');
        container.innerHTML = '<p>Error loading facility merge helpers.</p>';
        return;
    }

    const mergeApi = mergeToolkit.createApi({
        toArray,
        cleanText,
        isValueEmpty,
        normalizeTextKey,
        getFacilityDisplayName,
        getValueFromKeys,
    });

    const getProjectData = mergeToolkit.getProjectData;
    const isOperatorCategory = mergeToolkit.isOperatorCategory;
    const isLocationCategory = mergeToolkit.isLocationCategory;

    const buildLocationFacilityMap = projects => mergeApi.buildCategoryFacilityMapById(projects, isLocationCategory);
    const mergeAndDedupeFacilities = (rawFacilities, locationFacilitiesById) =>
        mergeApi.mergeAndDedupeFacilities(rawFacilities, locationFacilitiesById);

    // --- FileBird document-library matching (shared by operator + facility cards) ---
    // Find the FileBird folder that best matches a given name. Operators match
    // their parent folder (e.g. "Family Help & Wellness"); facilities match the
    // program subfolder nested beneath it.
    const findMatchingFolder = rawName => {
        if (!window.filebirdFolders || !Array.isArray(window.filebirdFolders)) return null;
        const name = cleanText(rawName).toLowerCase().trim();
        if (!name) return null;
        try {
            return matchFolderByName(window.filebirdFolders, name, isPlaceFolderName);
        } catch (e) {
            console.warn('[KOP] Folder matching error for "' + name + '":', e);
            return null;
        }
    };

    // Resolve a folder for a card: an explicit FileBird folder ID (set via the
    // wiki program picker) wins over fuzzy name matching, but only while that
    // folder still exists — folder merges delete IDs, so a stored ID missing
    // from the loaded folder list falls back to name matching. Returns a folder
    // object with at least an `id`, or null.
    const resolveDocFolder = (explicitId, rawName) => {
        const idNum = parseInt(explicitId, 10);
        if (Number.isFinite(idNum) && idNum > 0) {
            if (!Array.isArray(window.filebirdFolders)) {
                // Folder list not loaded (yet); trust the stored ID.
                return { id: idNum };
            }
            if (!window.filebirdFolderMap) {
                window.filebirdFolderMap = {};
                window.filebirdFolders.forEach(f => { window.filebirdFolderMap[String(f.id)] = f; });
            }
            if (window.filebirdFolderMap[String(idNum)]) {
                return window.filebirdFolderMap[String(idNum)];
            }
            // Stored ID is gone (folder merged/deleted) or the folder is
            // empty: fall back to name matching among populated folders.
        }
        return findMatchingFolder(rawName);
    };

    const buildDocLibraryHtml = (folder, extraClass) => {
        if (!folder) return '';
        const cls = extraClass ? ' ' + extraClass : '';
        return `
            <div class="field-row full-width-grid facility-document-row${cls}" id="documents-${folder.id}" data-documents-container="true">
                <span class="field-value doc-library-btn-wrap">
                    <button type="button" class="kop-doc-button doc-library-button" data-folder-id="${folder.id}" data-container-id="documents-${folder.id}">
                        ${kopIcon('folder-open')} View Document Library
                    </button>
                </span>
            </div>`;
    };

    // Research & Reports documents tagged with this facility or company at
    // /researchreports/ (research[], attached by kop_attach_research_to_projects
    // in inc/facility-v2-readers.php). Listed whether or not a FileBird folder
    // matches the name.
    const buildResearchListHtml = research => {
        const items = Array.isArray(research) ? research.filter(r => r && r.title) : [];
        if (!items.length) return '';
        const rows = items.map(r => {
            const title = escapeHtml(r.title);
            const titleHtml = r.url
                ? `<a href="${escapeAttribute(r.url)}" target="_blank" rel="noopener" class="facility-news-title">${title}</a>`
                : `<span class="facility-news-title">${title}</span>`;
            const meta = [r.byline, r.pages].filter(Boolean).map(escapeHtml);
            const metaHtml = meta.length ? `<div class="facility-news-meta">${meta.join(' &middot; ')}</div>` : '';
            const whyHtml = r.why ? `<div class="facility-news-meta">${escapeHtml(r.why)}</div>` : '';
            return `<li class="facility-news-item">${titleHtml}${metaHtml}${whyHtml}</li>`;
        }).join('');
        return `<ul class="facility-news-list facility-research-list">${rows}</ul>`;
    };

    // --- Main Rendering Logic ---

    let html = '<div class="facilities-database">';

    // One company project -> the group the sections render, or null when it
    // is not a parent company (no operator name, or fewer than 2 named
    // facilities: single-program records, address-keyed location clusters,
    // operator-less brand records). The list runs it on the index feed; an
    // opened section runs it again on that company's full record.
    const projectToGroup = (project, key, locationFacilitiesById) => {
        if (!project || typeof project !== 'object') return null;

        let projectData = (project.data && typeof project.data === 'object') ? project.data : project;
        let unwrapGuard = 0;
        while (projectData
            && typeof projectData === 'object'
            && !projectData.operator
            && !projectData.facilities
            && projectData.data
            && typeof projectData.data === 'object'
            && unwrapGuard < 2
        ) {
            projectData = projectData.data;
            unwrapGuard += 1;
        }
        const operator = projectData.operator || {};
        const facilities = mergeAndDedupeFacilities(
            projectData.facilities,
            locationFacilitiesById
        );

        const operatorHasName = !!(cleanText(operator.name) || cleanText(operator.currentName));
        if (!operatorHasName) return null;
        // Taken off the directory at KOP Tools > Directory Editor (its company page stays).
        if (operator.directoryHidden) return null;
        const namedFacilityCount = facilities.reduce((sum, f) => {
            const name = getFacilityDisplayName(f);
            return name && name.trim() ? sum + 1 : sum;
        }, 0);
        if (namedFacilityCount < 2) return null;

        return {
            key,
            id: Number(project.id) || 0,
            operator,
            facilities,
            name: cleanText(project.name),
            // The company's own page (/operator/<slug>/), stamped by the feed.
            profileUrl: cleanText(project.profile_url),
            // Explicit document-library folder ID (set via the wiki program
            // picker). Preferred over fuzzy folder-name matching when present.
            documentFolderId: projectData.documentFolderId || project.documentFolderId || null,
            linked_news: Array.isArray(project.linked_news) ? project.linked_news : [],
            linked_lawsuits: Array.isArray(project.linked_lawsuits) ? project.linked_lawsuits : [],
            research: Array.isArray(project.research) ? project.research : []
        };
    };

    // A company's full record (ensureOperatorBody) is merged with itself for
    // the facilities that also sit under a place: the list merges those with
    // that copy, which is the same record, and merging folds the lists some
    // records hold twice (staff, names) into one, as the list's copy did.
    let locationFacilitiesById = new Map();
    const selfMergeMap = project => {
        const projectData = getProjectData(project) || {};
        const linked = toArray(projectData.facilities)
            .filter(f => f && locationFacilitiesById.has(mergeApi.getFacilityId(f)));
        return mergeApi.buildCategoryFacilityMapById([{ data: { facilities: linked } }], () => true);
    };

    // Convert the new JSON structure to work with existing code
    let operatorGroups = [];
    if (facilitiesData && facilitiesData.projects) {
        const projectEntries = Object.entries(facilitiesData.projects)
            .filter(([, project]) => project && typeof project === 'object');
        const allProjects = projectEntries.map(([, project]) => project);
        locationFacilitiesById = buildLocationFacilityMap(allProjects);

        const seenOperatorKeys = new Set();
        projectEntries.forEach(([key, project]) => {
            if (!isOperatorCategory(project)) return;
            const group = projectToGroup(project, key, locationFacilitiesById);
            if (!group) return;

            const operatorNameKeySource = cleanText(group.operator.name) || cleanText(group.operator.currentName) || group.name;
            const operatorKey = operatorNameKeySource ? operatorNameKeySource.toLowerCase() : '';
            if (operatorKey) {
                if (seenOperatorKeys.has(operatorKey)) return;
                seenOperatorKeys.add(operatorKey);
            }
            operatorGroups.push(group);
        });
    } else if (Array.isArray(facilitiesData)) {
        // Handle old structure (fallback)
        operatorGroups = facilitiesData;
    } else if (facilitiesData && typeof facilitiesData === 'object') {
        operatorGroups = Object.values(facilitiesData);
    }

    if (!Array.isArray(operatorGroups) || operatorGroups.length === 0) {
        container.innerHTML = '<p>No facility operators found in the provided data.</p>';
        return;
    }

    // Sort operators alphabetically by name (falling back to empty string)
    operatorGroups.sort((a, b) => {
        const operatorA = a && a.operator ? a.operator : {};
        const operatorB = b && b.operator ? b.operator : {};
        const nameA = getOperatorPopularName(operatorA) || cleanText(operatorA.name) || cleanText(operatorA.currentName) || cleanText(a && a.name) || '';
        const nameB = getOperatorPopularName(operatorB) || cleanText(operatorB.name) || cleanText(operatorB.currentName) || cleanText(b && b.name) || '';
        return compareDisplayText(nameA, nameB);
    });

    // A facility's former names, aliases, owners and current operator, read
    // the same way for the card's header lines, the list search and the
    // old-name rows.
    const cleanHeaderText = value => cleanText(value).replace(/\s*\($/, '').trim();
    // A name as inc/name-eras.php keys it: no "Previously" lead-in, spacing and case aside.
    const eraNameKey = value => cleanText(value).replace(/\s+/g, ' ').trim()
        .replace(/^(?:previously|formerly|former|prior(?:\s+to)?)\b[\s:;,.\-–—]*/i, '').trim().toLowerCase();
    // Source data frequently stores historical markers ("Previously X",
    // "Formerly Y") inside fields that are rendered as present-tense
    // (operator, owner, alias). These helpers detect and strip those markers
    // so each value lands in the right line ("Formerly:" / "Previously owned
    // by:") and reads grammatically instead of e.g. "Operated by: Previously…".
    const HISTORICAL_PREFIX_RE = /^\s*(?:previously|formerly|former|prior(?:\s+to)?)\b[\s:;,.\-–—]*/i;
    const isHistoricalText = value => /\b(?:previously|former(?:ly)?|prior)\b/i.test(cleanText(value));
    const stripHistoricalPrefix = value => cleanHeaderText(value).replace(HISTORICAL_PREFIX_RE, '').trim();
    // Some records pack several names into one string ("A, B, C" or "A; B"),
    // and merged cards combine name lists from multiple source records. Split
    // them into individual names so they can be de-duplicated against each
    // other and across the Formerly / Also-known-as lines. Bare corporate
    // suffixes (Inc, LLC, …) are re-attached so "Foo, Inc." is not split.
    const CORP_SUFFIX_RE = /^(?:inc|llc|l\.l\.c|ltd|co|corp|corporation|company|llp|lp|plc|pllc|pc|p\.c|n\.a)\.?$/i;
    const splitNameList = value => {
        const out = [];
        cleanText(value).split(/\s*[;,]\s*/).map(part => part.trim()).filter(Boolean).forEach(part => {
            if (out.length && CORP_SUFFIX_RE.test(part)) {
                out[out.length - 1] = `${out[out.length - 1]}, ${part}`;
            } else {
                out.push(part);
            }
        });
        return out;
    };
    const expandNames = raw => (Array.isArray(raw) ? raw : (raw ? [raw] : [])).flatMap(splitNameList);

    const facilityNameInfo = (facility, facilityHeaderRaw) => {
        const formerNames = collectUniqueTexts(
            expandNames(getValueFromKeys(facility, ['identification.pastNames', 'pastNames', 'identification.formerNames', 'formerNames']))
        );
        // Aliases that are really historical ("Previously X") belong under
        // "Formerly", not "Also known as" — reclassify them.
        const rawOtherNames = collectUniqueTexts(
            expandNames(getValueFromKeys(facility, ['identification.otherNames', 'otherNames']))
        ).map(cleanHeaderText);
        const historicalOtherNames = rawOtherNames.filter(isHistoricalText).map(stripHistoricalPrefix);
        const normalizedFormerNames = collectUniqueTexts(
            formerNames.map(stripHistoricalPrefix),
            historicalOtherNames
        );
        const formerNameKeys = new Set(normalizedFormerNames.map(normalizeTextKey));
        // Drop anything already shown as a former name, plus the facility's own
        // display name (the card header already shows it), from the alias line.
        const selfNameKey = normalizeTextKey(facilityHeaderRaw || '');
        const otherNames = rawOtherNames
            .filter(name => !isHistoricalText(name))
            .filter(name => !formerNameKeys.has(normalizeTextKey(name)))
            .filter(name => normalizeTextKey(name) !== selfNameKey);
        const currentOp = getValueFromKeys(facility, ['identification.currentOperator', 'currentOperator', 'current_operator']);
        // Current owner(s) — privately-owned facilities store this instead of a
        // corporate operator. These keys are suppressed from "More details", so
        // surface them here or the owner info would be hidden entirely.
        const currentOwners = collectUniqueTexts(
            getValueFromKeys(facility, ['identification.currentOwners', 'currentOwners', 'current_owners', 'identification.currentOwner', 'currentOwner', 'current_owner'])
        );
        const previousOwners = collectUniqueTexts(
            getValueFromKeys(facility, ['identification.previousOwners', 'previousOwners', 'previous_owners', 'identification.previousOwner', 'previousOwner', 'previous_owner', 'identification.formerOwners', 'formerOwners', 'former_owners', 'identification.formerOwner', 'formerOwner', 'former_owner'])
        );

        // Some datasets place historical ownership strings in current-owner
        // fields (e.g. "Previously Stone Mountain School"). Reclassify those
        // entries so card copy reflects temporal context accurately.
        const currentOwnerList = [];
        const previousOwnerList = [...previousOwners];
        const legalNameAliases = [];
        currentOwners.forEach(owner => {
            const ownerText = cleanText(owner);
            if (!ownerText) return;
            const legalNameMatch = ownerText.match(/\b(?:new\s+)?legal\s+name\b[\s:;,-]*(.+)$/i);
            if (legalNameMatch) {
                const alias = cleanHeaderText(legalNameMatch[1]);
                if (alias) legalNameAliases.push(alias);
                return;
            }
            if (isHistoricalText(ownerText)) {
                    previousOwnerList.push(stripHistoricalPrefix(ownerText) || ownerText);
            } else {
                currentOwnerList.push(ownerText);
            }
        });
        return {
            formerNames,
            normalizedFormerNames,
            otherNames,
            aliasNames: collectUniqueTexts(otherNames, legalNameAliases),
            currentOp,
            currentOwnerList,
            previousOwnerList
        };
    };

    // What the closed list knows about one facility: the name its card is
    // matched by (data-facility), the text the search box reads, the status
    // filter, the violations filter and sort, and its old-name rows. Read from
    // the index feed for the list and from the full record for the card, so
    // both agree.
    const facilityListMeta = (facility, operatorName) => {
        const identification = facility && facility.identification ? facility.identification : {};
        const operatingPeriod = facility && facility.operatingPeriod ? facility.operatingPeriod : {};
        const facilityHeaderRaw = getFacilityDisplayName(facility);
        const names = facilityNameInfo(facility, facilityHeaderRaw);
        const recordName = cleanText(identification.name) || cleanText(identification.currentName) || cleanText(facilityHeaderRaw) || 'Unnamed Facility';
        const name = getFacilityPopularName(facility) || recordName;

        // Searchable text: facility name + former names + aliases + location
        const searchParts = [name];
        if (recordName !== name) searchParts.push(recordName);
        names.formerNames.forEach(n => searchParts.push(n));
        names.otherNames.forEach(n => searchParts.push(n));
        const facLocation = getMergedLocation(facility);
        if (facLocation) searchParts.push(facLocation);

        // Cross-reference rows for this facility's past/alternate names,
        // pointing back to its card inside this operator's section. The
        // facility's previous operators/owners ride along — the old name
        // is usually remembered together with who ran it at the time.
        // (The data doesn't record which owner goes with which name, so
        // the tile lists them jointly.)
        const facilityId = Number(facility && (facility.facility_id || facility.facilityId)) || 0;
        const aliasPastOperators = collectUniqueTexts(names.previousOwnerList)
            .filter(op => normalizeTextKey(op) !== normalizeTextKey(operatorName))
            .slice(0, 3);
        const nameThen = cleanText(facility && facility.nameUnderOperator);
        if (nameThen) searchParts.push(nameThen);
        const alsoThen = collectUniqueTexts(facility && facility.nameUnderOperatorAlso);
        if (alsoThen.length) searchParts.push(...alsoThen);
        const aliases = [];
        // Company and years set by hand for a name (inc/name-eras.php), by name.
        const erasByName = new Map(toArray(facility && facility.nameEras).map(era => [eraNameKey(era.name), era]));
        collectUniqueTexts(names.normalizedFormerNames, names.aliasNames, nameThen ? [name] : [], recordName !== name ? [recordName] : []).forEach(alias => {
            if (normalizeTextKey(alias) === normalizeTextKey(nameThen || name)) return;
            aliases.push({ alias, target: operatorName, facility: name, pastOperators: aliasPastOperators,
                edit: facilityId ? 'facility:' + facilityId + ':names' : '',
                fid: facilityId, era: erasByName.get(eraNameKey(alias)) || null });
        });

        return {
            name,
            search: searchParts.join(' | '),
            status: (cleanText(operatingPeriod.status) || 'Unknown').toLowerCase().replace(/[^a-z0-9]+/g, '-'),
            violations: facilityHasViolationsFlag(facility),
            reports: facilityInspectionReportCount(facility),
            aliases
        };
    };

    // Generate operator sections
    // Cross-reference rows: every past/alternate name becomes its own index
    // entry linking to the current profile ("Island View RTC — see Elevations
    // RTC"). Collected while rendering, emitted after the real sections.
    const aliasEntries = [];
    const renderedOperatorKeys = new Set();

    // A section is drawn in two steps. 'list' gives the closed section: its
    // header, and the facts the search, filters, sort and old-name rows read
    // (facilityListMeta). 'body' gives its contents, built from the company's
    // full record the first time it is opened (ensureOperatorBody).
    const renderOperator = (operatorGroup, mode, sectionIndex) => {
        const operator = operatorGroup && operatorGroup.operator ? operatorGroup.operator : {};
        const rawFacilities = toArray(operatorGroup && operatorGroup.facilities).slice();

        const facilities = rawFacilities.filter(f => {
            if (!f) return false;
            // Enhanced name check for deduplication
            const name = getFacilityDisplayName(f);

            // FILTER: exclude known corporate entities from being listed as facilities
            // This prevents data errors where a parent company is listed as a facility of another
            const corporateNames = [
                'acadia healthcare', 'acadia health care',
                'universal health services', 'uhs',
                'family help & wellness', 'family help and wellness', 'fhw',
                'sequel youth and family services', 'sequel',
                'aspen education group', 'aspen education',
                'kids centers of america',
                'innerchange',
                'altior healthcare'
            ];

            if (name) {
                const lowerName = name.toLowerCase().trim();
                // Check for exact match or name being just the corporate name
                if (corporateNames.includes(lowerName)) return false;
                // Check if name is exactly one of the corporate names but maybe with "Inc" etc.
                const strippedName = lowerName.replace(/\s+(inc|llc|ltd|corp|corporation)\.?$/g, '');
                if (corporateNames.includes(strippedName)) return false;
            }

            return !!normalizeTextKey(name);
        });

        // Check if this is a privately owned facility (has isPrivatelyOwned flag set)
        const hasPrivateOwner = facilities.some(f => f && f.isPrivatelyOwned === true);

        // Get the actual operator name (not the project name)
        const actualOperatorName = getValueFromKeys(operator, [
            'name', 'currentName', 'operatorName', 'ownerName', 'companyName',
            'current_name', 'operator_name', 'owner_name', 'company_name',
            'title'
        ]);

        // Determine display name: if privately owned, show that; otherwise use operator name or project name
        let operatorName;
        if (hasPrivateOwner && !actualOperatorName) {
            operatorName = 'Privately Owned';
        } else if (actualOperatorName) {
            operatorName = actualOperatorName;
        } else {
            operatorName = cleanText(operatorGroup && operatorGroup.name) || 'Unknown Parent Company';
        }

        // Do not display operators with an unknown name.
        if (operatorName === 'Unknown Parent Company') {
            return null;
        }
        // The heading shows its popular name, if picked; operatorName stays the record's, for matching.
        const operatorShownName = getOperatorPopularName(operator) || operatorName;

        // Operator-level searchable text: display name + the organization's
        // alternate/past names + the project name, so searching an old or
        // alternate org name still surfaces the whole section (facility cards
        // already index their own former/other names separately). For search
        // purposes a comma-joined alias string works as-is, so plain array
        // coercion is enough here.
        const toNameArray = raw => (Array.isArray(raw) ? raw : (raw ? [raw] : []));
        const operatorAltNames = collectUniqueTexts(
            toNameArray(getValueFromKeys(operator, [
                'otherNames', 'other_names', 'aliases', 'alternateNames'
            ])),
            toNameArray(getValueFromKeys(operator, [
                'pastNames', 'past_names', 'formerNames', 'former_names'
            ]))
        );
        const operatorSearchText = collectUniqueTexts(
            [operatorShownName, operatorName],
            operatorAltNames,
            [cleanText(operatorGroup && operatorGroup.name) || '']
        ).join(' | ');

        if (mode === 'list') {
            renderedOperatorKeys.add(normalizeTextKey(operatorName));
            operatorAltNames.forEach(alias => {
                aliasEntries.push({ alias, target: operatorName, facility: '',
                    edit: operatorGroup && operatorGroup.id ? 'operator:' + operatorGroup.id + ':names' : '' });
            });
        }

        // Sort facilities alphabetically by name
        facilities.sort((a, b) => {
            return compareDisplayText(getFacilityCardName(a), getFacilityCardName(b));
        });

        // Build operator header with Name - add class for long names or long words
        const hasLongWord = operatorShownName.split(' ').some(word => word.length > 14);
        const isTooLong = operatorShownName.length > 25;
        const operatorNameClass = (hasLongWord || isTooLong) ? 'operator-name operator-name-long' : 'operator-name';
        const operatorHeaderName = escapeHtml(operatorShownName);
        let operatorHeader = `<span class="${operatorNameClass}">${operatorHeaderName}</span>`;
        // Build location and years - each on separate lines
        let locationYearsLine = '';
        const locationLines = [];

        const operatorLocation = getMergedLocation(operator);
        if (operatorLocation) {
            locationLines.push(`<div>${escapeHtml(operatorLocation)}</div>`);
        }

        let opYears = getValueFromKeys(operator, ['operatingPeriod', 'yearsActive', 'operating_period', 'years_active']);
        if (!opYears || typeof opYears === 'object') {
             const start = getValueFromKeys(operator, ['founded', 'yearFounded', 'year_founded', 'operatingPeriod.startYear', 'operating_period.start_year']);
             if (start) {
                 const end = getValueFromKeys(operator, ['operatingPeriod.endYear', 'operating_period.end_year']) || 'Present';
                 opYears = `${start}-${end}`;
             }
        }

        if (opYears && typeof opYears === 'string') {
            locationLines.push(`<div>${escapeHtml(opYears)}</div>`);
        }

        if (locationLines.length > 0) {
            locationYearsLine = `<span class="operator-location">${locationLines.join('')}</span>`;
        }

        // The company's own page, on the card itself (Claude note #2: no clear link to it before).
        // A link inside <summary> follows the link without opening the card.
        const operatorProfileUrl = cleanText(operatorGroup && operatorGroup.profileUrl);
        const operatorProfileLink = operatorProfileUrl
            ? `<a class="operator-profile-link" href="${escapeAttribute(operatorProfileUrl)}">Company profile</a>`
            : '';

        if (mode === 'list') {
            const facilityMeta = facilities.map(facility => facilityListMeta(facility, operatorName));
            facilityMeta.forEach(meta => meta.aliases.forEach(entry => aliasEntries.push(entry)));
            // Aggregates read by handleSort / filterFacilities.
            const operatorViolationFacilities = facilityMeta.filter(meta => meta.violations).length;
            const operatorReportCount = facilityMeta.reduce((sum, meta) => sum + meta.reports, 0);
            return {
                facilities: facilityMeta,
                html: '<details class="operator-section" data-section="' + sectionIndex + '" data-operator="' + escapeAttribute(operatorName) + '" data-operator-shown="' + escapeAttribute(operatorShownName) + '" data-operator-search="' + escapeAttribute(operatorSearchText) + '" data-violation-facilities="' + operatorViolationFacilities + '" data-report-count="' + operatorReportCount + '" data-kop-bug-feature="program-index/operator-card" data-kop-bug-label="Operator: ' + escapeAttribute(operatorShownName) + '">' +
                    '<summary class="operator-header">' +
                        operatorHeader +
                        locationYearsLine +
                        operatorProfileLink +
                    '</summary>' +
                '</details>'
            };
        }

        const operatorFieldKeys = {
            status: ['status', 'operatingPeriod.status', 'operating_period.status'],
            headquarters: ['headquarters', 'hq_location', 'location', 'address'],
            founded: ['founded', 'yearFounded', 'year_founded'],
            parentCompanies: ['parentCompanies', 'parent_companies', 'parentCompany', 'parent_company', 'parents'],
            investors: ['investors', 'investor', 'investmentFirms', 'investment_firms'],
            owners: ['owners', 'owner', 'currentOwners', 'currentOwner', 'current_owners', 'current_owner', 'ownership', 'ownershipStructure', 'ownership_structure'],
            websites: ['websites', 'website', 'links', 'profileLinks', 'urls'],
            founders: ['keyStaff.founders', 'founders'],
            ceo: ['keyStaff.ceo', 'ceo', 'chiefExecutiveOfficer', 'chief_executive_officer'],
            executives: ['keyStaff.keyExecutives', 'keyStaff.executives', 'keyExecutives', 'executives']
        };

        // Build other operator data
        let otherOperatorData = '';

        // Helper to render a single item (handles objects in arrays)
        const renderItemOp = (item) => {
            if (isValueEmpty(item)) return '';
            if (typeof item === 'boolean') return item ? 'Yes' : ''; // strict boolean check
            if (typeof item === 'string') {
                // Double-check string isn't a placeholder
                if (isValueEmpty(item)) return '';
                return escapeHtml(item);
            }
            if (typeof item === 'number') return escapeHtml(String(item));
            if (typeof item === 'object' && !Array.isArray(item)) {

                // Handle clickable links in objects
                if (item.url && typeof item.url === 'string' && (item.url.startsWith('http') || item.url.startsWith('/'))) {
                    const label = item.displayText || item.name || item.text || item.url;
                    return `<a href="${escapeAttribute(item.url)}" target="_blank" rel="noopener">${escapeHtml(label)}</a>`;
                }

                const parts = [];
                Object.entries(item).forEach(([k, v]) => {     
                    if (!isValueEmpty(v)) {
                        if (k === 'name' || k === 'value' || k === 'text') {
                            parts.push(escapeHtml(v));
                        } else if (k !== 'role' || v.trim()) { 
                            parts.push(escapeHtml(v));
                        }
                    }
                });
                return parts.join(' - ');
            }
            return escapeHtml(String(item));
        };

        const normalizeDisplayItems = (value, splitComma = false) => {
            const items = Array.isArray(value)
                ? value
                : isValueEmpty(value)
                    ? []
                    : [value];

            return items.flatMap(item => {
                if (!splitComma || typeof item !== 'string') return [item];
                return item.split(/\s*,\s*/).map(part => part.trim()).filter(Boolean);
            }).filter(item => !isValueEmpty(item));
        };

        const operatorStatusValue = getValueFromKeys(operator, operatorFieldKeys.status);
        const operatorHeadquartersValue = getValueFromKeys(operator, operatorFieldKeys.headquarters) || operatorLocation;
        const operatorFoundedValue = getValueFromKeys(operator, operatorFieldKeys.founded);
        const operatorPeriodValue = typeof opYears === 'string' ? opYears : '';

        const operatorFactItems = [];
        if (!isValueEmpty(operatorStatusValue)) {
            operatorFactItems.push({ label: 'Status', value: escapeHtml(operatorStatusValue) });
        }
        if (!isValueEmpty(operatorFoundedValue)) {
            operatorFactItems.push({ label: 'Founded', value: escapeHtml(String(operatorFoundedValue)) });
        }
        if (!isValueEmpty(operatorHeadquartersValue) && normalizeTextKey(operatorHeadquartersValue) !== normalizeTextKey(operatorLocation)) {
            operatorFactItems.push({ label: 'Headquarters', value: escapeHtml(operatorHeadquartersValue) });
        }
        if (!isValueEmpty(operatorPeriodValue) && normalizeTextKey(operatorPeriodValue) !== normalizeTextKey(opYears)) {
            operatorFactItems.push({ label: 'Operating period', value: escapeHtml(operatorPeriodValue) });
        }

        const operatorFactsHtml = operatorFactItems.length
            ? renderDetailSection(
                'At a glance',
                `<div class="facility-facts-grid">${
                    operatorFactItems.map(item => `
                        <div class="facility-fact">
                            <span class="facility-fact-label">${item.label}</span>
                            <span class="facility-fact-value">${item.value}</span>
                        </div>
                    `).join('')
                }</div>`,
                'operator-facts-section'
            )
            : '';

        // Parent-company profiles surface their investors and owners instead of
        // a "parent companies" section (they ARE the parent company, so listing a
        // parent above them is misleading — see the FHW/CEDU mix-up).
        const investorItems = normalizeDisplayItems(
            getValueFromKeys(operator, operatorFieldKeys.investors),
            true
        ).map(item => renderItemOp(item)).filter(Boolean);

        const operatorInvestorsHtml = investorItems.length
            ? renderDetailSection(
                'Investors',
                `<div class="resource-chip-list">${
                    investorItems.map(item => `<span class="resource-chip">${item}</span>`).join('')
                }</div>`,
                'operator-investors-section'
            )
            : '';

        const ownerItems = normalizeDisplayItems(
            getValueFromKeys(operator, operatorFieldKeys.owners),
            true
        ).map(item => renderItemOp(item)).filter(Boolean);

        const operatorOwnersHtml = ownerItems.length
            ? renderDetailSection(
                'Owners',
                `<div class="resource-chip-list">${
                    ownerItems.map(item => `<span class="resource-chip">${item}</span>`).join('')
                }</div>`,
                'operator-owners-section'
            )
            : '';

        const websiteItems = normalizeDisplayItems(getValueFromKeys(operator, operatorFieldKeys.websites));
        // A program's own site: archived copy first, live site only through
        // /go/ (js/shared/program-links.js, docs/FIX-PLAN-2026-09.md item 11).
        const websiteLinks = websiteItems.map(item => {
            const url = typeof item === 'string' ? item : (item && typeof item.url === 'string' ? item.url : '');
            if (!url) return renderItemOp(item);
            return (window.KOP && window.KOP.programLinks) ? window.KOP.programLinks.html(url, { max: 60 }) : escapeHtml(url);
        }).filter(Boolean);

        const operatorWebsitesHtml = websiteLinks.length
            ? renderDetailSection(
                'Websites',
                `<div class="operator-link-list">${
                    websiteLinks.map(link => `<div class="operator-link-item">${link}</div>`).join('')
                }</div>`,
                'operator-websites-section'
            )
            : '';

        const founderItems = normalizeDisplayItems(getValueFromKeys(operator, operatorFieldKeys.founders), true)
            .map(item => renderItemOp(item))
            .filter(Boolean);
        const executiveItems = normalizeDisplayItems(getValueFromKeys(operator, operatorFieldKeys.executives), true)
            .map(item => renderItemOp(item))
            .filter(Boolean);
        const ceoValueRaw = getValueFromKeys(operator, operatorFieldKeys.ceo);
        const ceoValue = isValueEmpty(ceoValueRaw) ? '' : renderItemOp(ceoValueRaw);

        let operatorPeopleRows = '';
        if (founderItems.length) {
            operatorPeopleRows += `<div class="field-row"><span class="field-label">Founders</span><span class="field-value">${founderItems.join(', ')}</span></div>`;
        }
        if (ceoValue) {
            operatorPeopleRows += `<div class="field-row"><span class="field-label">CEO</span><span class="field-value">${ceoValue}</span></div>`;
        }
        if (executiveItems.length) {
            operatorPeopleRows += `<div class="field-row"><span class="field-label">Key executives</span><span class="field-value">${executiveItems.join(', ')}</span></div>`;
        }

        const operatorPeopleHtml = operatorPeopleRows
            ? renderDetailSection(
                'Key staff',
                `<div class="facility-detail-grid">${operatorPeopleRows}</div>`,
                'operator-people-section'
            )
            : '';

        const suppressedOperatorFieldKeys = new Set([
            'name', 'currentName', 'operatorName', 'ownerName', 'companyName',
            'current_name', 'operator_name', 'owner_name', 'company_name',
            'title',
            'status', 'operatingPeriod.status', 'operating_period.status',
            'headquarters', 'hq_location', 'location', 'address',
            'founded', 'yearFounded', 'year_founded',
            'operatingPeriod', 'operating_period', 'yearsActive', 'years_active',
            'operatingPeriod.startYear', 'operatingPeriod.endYear',
            'operating_period.start_year', 'operating_period.end_year',
            ...operatorFieldKeys.parentCompanies,
            ...operatorFieldKeys.investors,
            ...operatorFieldKeys.owners,
            ...operatorFieldKeys.websites,
            ...operatorFieldKeys.founders,
            ...operatorFieldKeys.ceo,
            ...operatorFieldKeys.executives
        ]);

        const shouldSuppressOperatorField = key => {
            if (!key || typeof key !== 'string') return false;
            if (suppressedOperatorFieldKeys.has(key)) return true;
            if (/^(locationDetails|location_details)\.(city|state)$/i.test(key)) return true;
            // Split copies of the place the header shows, and the history writer's bookkeeping
            // (status, seed hash, review notes are for KOP Tools, never readers).
            if (/^(headquarters|location)(City|State)$/.test(key)) return true;
            if (/^history(Status|SeedHash|ReviewNotes)$/.test(key)) return true;
            const lower = key.toLowerCase();
            if (/(^|\.)(source_?project_?id|project_?id|post_?id|wp_?id|master_?id|record_?id|row_?id|document_?folder_?id|_?id|slug|guid|uuid|created_?at|updated_?at|modified_?at)$/.test(lower)) return true;
            return false;
        };

        // Function to recursively render all fields from an object
        const renderAllObjectFieldsOp = (obj, prefix = '', depth = 0) => {
            if (!obj || typeof obj !== 'object' || depth > 3) return [];
            const fields = [];

                                    // Skip ONLY special handling keys. 
                                    // We want everything else to show in details, even if it repeats header info (completeness > aesthetics)
                                    const skipFullKeys = [
                                        'resources', // Handled separately
                                        'fieldNotes' // Handled separately
                                    ];            Object.keys(obj).forEach(key => {
                const fullKey = prefix ? `${prefix}.${key}` : key;
                const value = obj[key];

                // Skip keys already shown in header (top-level only for operators)
                if (depth === 0 && skipFullKeys.includes(key)) return;

                // Skip empty values
                if (isValueEmpty(value)) return;

                if (Array.isArray(value)) {
                    if (value.length > 0 && !value.every(isValueEmpty)) {
                        const label = formatFieldLabel(fullKey);
                        const isUrl = value.some(v => typeof v === 'string' && (v.startsWith('http://') || v.startsWith('https://'))); 
                        fields.push({ key: fullKey, label, value: value, isList: true, renderListAsLinks: isUrl });
                    }
                } else if (typeof value === 'object' && Object.keys(value).length > 0) {
                    fields.push(...renderAllObjectFieldsOp(value, fullKey, depth + 1));
                } else if (typeof value === 'boolean') {       
                    if (value) {
                         const label = formatFieldLabel(fullKey);
                         fields.push({ key: fullKey, label, value: 'Yes' });
                    }
                } else {
                    const label = formatFieldLabel(fullKey);
                    const textValue = cleanText(value);
                    // Double-check: skip empty/placeholder values like "No", "None", etc.
                    if (textValue && !isValueEmpty(textValue)) {
                        fields.push({ key: fullKey, label, value: textValue });
                    }
                }
            });

            return fields;
        };

        // Operator-level field notes: consumed inline for fields rendered in
        // "More details" below; anything left over gets its own section so no
        // saved note is silently dropped.
        const operatorFieldNotes = (operator && operator.fieldNotes) || {};
        const usedOperatorNoteKeys = new Set();

        // Get all fields from the operator object
        const operatorFields = renderAllObjectFieldsOp(operator);

        operatorFields.forEach(field => {
            if (shouldSuppressOperatorField(field.key)) return;
            if (isValueEmpty(field.value)) return;
            if (isUsCountryField(field.key, field.value)) return;

            let renderedValue = '';
            let isProse = false;

            if (field.isList) {
                const items = Array.isArray(field.value) ? field.value : [field.value];
                const validItems = items.filter(i => !isValueEmpty(i));

                if (!validItems.length) return;

                if (field.renderListAsLinks) {
                    renderedValue = validItems.map(url => {
                        if (typeof url !== 'string') return '';
                        return (window.KOP && window.KOP.programLinks) ? window.KOP.programLinks.html(url, { max: 50 }) : escapeHtml(url);
                    }).filter(Boolean).join('<br>');
                } else if (isProseList(validItems)) {
                    isProse = true;
                    renderedValue = validItems.map(item => `<span class="field-prose-item">${renderItemOp(item)}</span>`).join('');
                } else {
                    renderedValue = validItems.map(item => renderItemOp(item)).filter(Boolean).join(', ');
                }
            } else {
                renderedValue = escapeHtml(field.value);
                isProse = isProseList([field.value]);
            }

            if (!renderedValue || isValueEmpty(renderedValue)) return;

            const operatorRowClass = isProse ? 'field-row full-width-grid' : 'field-row';
            if (field.label) {
                otherOperatorData += `<div class="${operatorRowClass}"><span class="field-label">${escapeHtml(field.label)}</span><span class="field-value">${renderedValue}</span></div>`;
                otherOperatorData += renderInlineFieldNotes(field.key, operatorFieldNotes, usedOperatorNoteKeys);  
            } else {
                otherOperatorData += `<div class="${operatorRowClass}"><span class="field-value">${renderedValue}</span></div>`;
            }
        });

        const operatorLeftoverNoteRows = Object.keys(operatorFieldNotes)
            .filter(key => !usedOperatorNoteKeys.has(key))
            .map(key => {
                const notes = getNotesForKey(operatorFieldNotes, key);
                if (!notes.length) return '';
                return `<div class="field-row full-width-grid"><span class="field-label">${escapeHtml(formatFieldLabel(key))}</span><span class="field-value">${notes.map(note => escapeHtml(note)).join('; ')}</span></div>`;
            })
            .filter(Boolean)
            .join('');
        const operatorFieldNotesSectionHtml = operatorLeftoverNoteRows
            ? renderDetailSection(
                'Field notes',
                `<div class="facility-detail-grid">${operatorLeftoverNoteRows}</div>`,
                'operator-fieldnotes-section'
            )
            : '';

        // With a company page, its history, notes and sources are read there, laid out for
        // reading; the card keeps the quick facts and the programs (Claude note #2).
        const additionalOperatorDetailsHtml = operatorProfileUrl
            ? ''
            : otherOperatorData
            ? renderDetailSection(
                'More details',
                `<div class="facility-detail-grid">${otherOperatorData}</div>`,
                'operator-additional-section'
            )
            : '';

        // Parent-company document library: match a FileBird folder by the
        // operator name. This is typically the top-level operator folder, so its
        // library surfaces every document across the operator's program subfolders.
        const operatorFolder = resolveDocFolder(
            operatorGroup.documentFolderId,
            cleanText(operator.name) || cleanText(operator.currentName) || operatorName
        );
        const operatorResearchHtml = buildResearchListHtml(operatorGroup.research);
        const operatorDocLibraryHtml = (operatorFolder || operatorResearchHtml)
            ? renderDetailSection(
                'Documents',
                operatorResearchHtml + buildDocLibraryHtml(operatorFolder, 'operator-document-row'),
                'operator-documents-section'
            )
            : '';

        // Operator-level linked news (articles linked to the company/operator row
        // itself, attached as project.linked_news by the server).
        const operatorLinkedNews = Array.isArray(operatorGroup.linked_news) ? operatorGroup.linked_news : [];
        let operatorLatestNewsHtml = '';
        let operatorNewsSectionHtml = '';
        if (operatorLinkedNews.length > 0) {
            const fmtDate = value => {
                if (!value) return '';
                const ts = Date.parse(value);
                if (isNaN(ts)) return value;
                return new Date(ts).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
            };
            const itemsHtml = operatorLinkedNews.map(n => {
                const title = escapeHtml(n.display_title || n.article_title || '(untitled)');
                const titleHtml = n.article_url
                    ? `<a href="${escapeAttribute(newsHref(n))}" target="_blank" rel="noopener" class="facility-news-title">${title}</a>${newsArchiveHtml(n)}`
                    : `<span class="facility-news-title">${title}</span>`;
                const meta = [];
                if (n.publication_name) meta.push(escapeHtml(n.publication_name));
                if (n.publication_date) meta.push(escapeHtml(fmtDate(n.publication_date)));
                return `<li class="facility-news-item">${titleHtml}${meta.length ? `<div class="facility-news-meta">${meta.join(' &middot; ')}</div>` : ''}</li>`;
            }).join('');
            operatorNewsSectionHtml = renderDetailSection(
                `News (${operatorLinkedNews.length})`,
                `<ul class="facility-news-list">${itemsHtml}</ul>`,
                'operator-news-section'
            );

            const latest = operatorLinkedNews[0];
            const latestTitle = escapeHtml(latest.display_title || latest.article_title || '(untitled)');
            const latestTitleHtml = latest.article_url
                ? `<a href="${escapeAttribute(newsHref(latest))}" target="_blank" rel="noopener" class="facility-latest-news-title">${latestTitle}</a>${newsArchiveHtml(latest)}`
                : `<span class="facility-latest-news-title">${latestTitle}</span>`;
            const latestMeta = [];
            if (latest.publication_name) latestMeta.push(escapeHtml(latest.publication_name));
            if (latest.publication_date) latestMeta.push(escapeHtml(fmtDate(latest.publication_date)));
            const moreCount = operatorLinkedNews.length - 1;
            operatorLatestNewsHtml = `<div class="facility-latest-news operator-latest-news">
                    <span class="facility-latest-news-label">${kopIcon('newspaper')} Latest news</span>
                    ${latestTitleHtml}
                    ${latestMeta.length ? `<span class="facility-latest-news-meta">${latestMeta.join(' &middot; ')}</span>` : ''}
                    ${moreCount > 0 ? `<span class="facility-latest-news-more">+${moreCount} more below</span>` : ''}
                </div>`;
        }

        // Operator-level linked lawsuits, mirroring the news treatment above.
        const operatorLawsuitBits = renderLawsuitBits(operatorGroup.linked_lawsuits, 'operator-lawsuits-section');

        const operatorSectionsHtml = [
            operatorNewsSectionHtml,
            operatorLawsuitBits.section,
            operatorFactsHtml,
            operatorInvestorsHtml,
            operatorOwnersHtml,
            operatorWebsitesHtml,
            operatorPeopleHtml,
            operatorDocLibraryHtml,
            additionalOperatorDetailsHtml,
            operatorProfileUrl ? '' : operatorFieldNotesSectionHtml
        ].join('');

        const operatorDetailsDiv = operatorSectionsHtml
            ? `<div class="operator-details">${operatorSectionsHtml}</div>`
            : '';

        const operatorProfileBar = operatorProfileUrl
            ? `<p class="operator-profile-bar"><a class="operator-profile-bar-link" href="${escapeAttribute(operatorProfileUrl)}">Open the ${escapeHtml(operatorShownName)} company page</a> <span>History, people, documents and sources</span></p>`
            : '';

        let html = '<div class="operator-content-scrollable">' +
                    operatorProfileBar +
                    operatorLatestNewsHtml +
                    operatorLawsuitBits.strip +
                    operatorDetailsDiv +
                    '<div class="kop-submit-info-row"><button type="button" class="kop-submit-info-btn" data-kop-submit-type="operator" data-kop-submit-name="' + escapeAttribute(operatorName) + '">Submit info about this operator</button></div>';

        facilities.forEach(facility => {
            const identification = facility && facility.identification ? facility.identification : {};
            const facilityDetails = facility && facility.facilityDetails ? facility.facilityDetails : {};
            const ageRange = facilityDetails && facilityDetails.ageRange ? facilityDetails.ageRange : {};
            const staff = facility && facility.staff ? facility.staff : {};
            const accreditations = facility && facility.accreditations ? facility.accreditations : {};
            const operatingPeriod = facility && facility.operatingPeriod ? facility.operatingPeriod : {};
            const memberships = joinList(facility && facility.memberships);
            const licensing = joinList(facility && facility.licensing);
            const profileLinks = joinList(facility && facility.profileLinks);
            const fieldNotes = (facility && facility.fieldNotes) || {};
            const usedFieldNoteKeys = new Set();

            const statusLabelRaw = cleanText(operatingPeriod.status) || 'Unknown';
            const statusClass = statusLabelRaw.toLowerCase().replace(/[^a-z0-9]+/g, '-');
            const statusLabel = escapeHtml(statusLabelRaw);
            // Only show the status badge when a real status exists; an absent or
            // "unknown"/placeholder status renders no badge at all.
            const hasStatus = !isValueEmpty(operatingPeriod.status);

            // Build facility header with Name - Enhanced lookup
            const facilityHeaderRaw = getFacilityCardName(facility);
            const facilityHeader = escapeHtml(facilityHeaderRaw || 'Unnamed Facility');
            // The record's own name, when the card is headed by another: "Now known as" after an earlier name
            // (the name under this company, or a past name picked as the popular one), else "Also known as".
            const facilityRecordName = getFacilityDisplayName(facility);
            const facilityNameThen = cleanText(facility && facility.nameUnderOperator);
            const facilityPopular = getFacilityPopularName(facility);
            const popularIsPast = !facilityNameThen && facilityPopular !== '' && collectUniqueTexts(
                expandNames(getValueFromKeys(facility, ['identification.pastNames', 'pastNames', 'identification.formerNames', 'formerNames'])))
                .some(n => normalizeTextKey(n) === normalizeTextKey(facilityPopular));
            const facilityNowName = facilityHeaderRaw !== facilityRecordName && (facilityNameThen || popularIsPast) ? facilityRecordName : '';
            const facilityAlsoName = facilityHeaderRaw !== facilityRecordName && !facilityNowName ? facilityRecordName : '';

            // Data for display above the "cut"
            const facilityLocation = getMergedLocation(facility) ? escapeHtml(getMergedLocation(facility)) : '';

            let yearRange = '';
            // v2 records keep the text under operatingPeriod (inc/facility-store.php).
            let facYears = getValueFromKeys(facility, ['operatingPeriod.yearsOfOperation', 'yearsOfOperation', 'yearsActive', 'years_active', 'operating_period_text']);
            if (facYears && typeof facYears === 'string') {
                yearRange = escapeHtml(facYears);
            } else {
                const startYear = getValueFromKeys(operatingPeriod, ['startYear', 'start_year']) || 
                                  getValueFromKeys(facility, ['founded', 'yearFounded', 'opened', 'startYear', 'year_founded', 'start_year', 'operatingPeriod.startYear']);
                if (startYear) {
                    const endYear = getValueFromKeys(operatingPeriod, ['endYear', 'end_year']) || 'Present';
                    yearRange = escapeHtml(`${startYear}-${endYear}`);
                }
            }

            // Former names, aliases and owners (facilityNameInfo, shared with
            // the list's search and old-name rows).
            const {
                normalizedFormerNames, aliasNames,
                currentOp, currentOwnerList, previousOwnerList
            } = facilityNameInfo(facility, facilityHeaderRaw);

            let subtextParts = [];

            if (facilityNowName) subtextParts.push(`Now known as: ${escapeHtml(facilityNowName)}`);
            if (facilityNameThen && facilityNowName) {
                const thenYears = cleanText(facility.nameUnderOperatorYears);
                if (thenYears) subtextParts.push(`Under this name: ${escapeHtml(thenYears)}`);
                const alsoThen = collectUniqueTexts(facility.nameUnderOperatorAlso);
                if (alsoThen.length) subtextParts.push(`Also called under this company: ${escapeHtml(alsoThen.join(', '))}`);
            }

            const formerNamesShown = normalizedFormerNames.filter(n => normalizeTextKey(n) !== normalizeTextKey(facilityHeaderRaw));
            if (formerNamesShown.length > 0) {
                subtextParts.push(`Formerly: ${escapeHtml(formerNamesShown.join(', '))}`);
            }

            const aliasNamesShown = facilityAlsoName ? collectUniqueTexts([facilityAlsoName], aliasNames) : aliasNames;
            if (aliasNamesShown.length > 0) {
                subtextParts.push(`Also known as: ${escapeHtml(aliasNamesShown.join(', '))}`);
            }

            const uniqueCurrentOwners = collectUniqueTexts(currentOwnerList);
            const uniquePreviousOwners = collectUniqueTexts(previousOwnerList);

            if (uniqueCurrentOwners.length > 0) {
                subtextParts.push(`Owned by: ${escapeHtml(uniqueCurrentOwners.join(', '))}`);
            }

            if (uniquePreviousOwners.length > 0) {
                subtextParts.push(`Previously owned by: ${escapeHtml(uniquePreviousOwners.join(', '))}`);
            }

            if (currentOp && !isValueEmpty(currentOp)) {
                const currentOpText = cleanText(currentOp);
                // Some datasets stuff historical strings ("Previously X; Y") into
                // the current-operator field. Those are already surfaced by the
                // "Previously owned by" line, so don't re-assert them as the
                // present-day operator (which also reads ungrammatically).
                if (isHistoricalText(currentOpText)) {
                    // skip: covered by previous-owner/former-name copy above
                } else if (statusClass === 'transferred' || statusClass === 'acquired') {
                    // For transferred/acquired records, avoid asserting this is the
                    // present-day operator because source data can be historical.
                    subtextParts.push(`<strong>Operator at transfer: ${escapeHtml(currentOp)}</strong>`);
                }
                // If open but listed under a different parent (historical context), might still be useful
                else if (statusClass === 'open' && cleanText(operatorName) !== currentOpText) {
                     subtextParts.push(`Currently operated by: ${escapeHtml(currentOp)}`);
                }
            }

            let otherNamesHtml = '';
            if (subtextParts.length > 0) {
                otherNamesHtml = `<div class="facility-header-subtext">${subtextParts.join('<br>')}</div>`;
            }

            const facilityFieldKeys = {
                type: [
                    'facilityDetails.type', 'type', 'programType', 'program_type',
                    'facilityType', 'facility_type', 'category', 'identification.type'
                ],
                capacity: [
                    'facilityDetails.capacity', 'capacity', 'licensedCapacity',
                    'licensed_capacity', 'maxCapacity', 'max_capacity'
                ],
                gender: [
                    'facilityDetails.gender', 'gender', 'servedGender',
                    'served_gender', 'sex'
                ],
                ageRangeText: [
                    'facilityDetails.ageRange.label', 'facilityDetails.ageRange.display',
                    'facilityDetails.ageRange.text', 'ageRange.label',
                    'ageRange.display', 'ageRange.text',
                    'facilityDetails.ageRange', 'ageRange', 'age_range'
                ],
                ageMin: [
                    'facilityDetails.ageRange.min', 'facilityDetails.ageRange.minimum',
                    'facilityDetails.ageRange.minAge', 'facilityDetails.ageRange.min_age',
                    'ageRange.min', 'ageRange.minimum', 'ageRange.minAge',
                    'ageRange.min_age', 'ageMin', 'age_min'
                ],
                ageMax: [
                    'facilityDetails.ageRange.max', 'facilityDetails.ageRange.maximum',
                    'facilityDetails.ageRange.maxAge', 'facilityDetails.ageRange.max_age',
                    'ageRange.max', 'ageRange.maximum', 'ageRange.maxAge',
                    'ageRange.max_age', 'ageMax', 'age_max'
                ],
                notes: [
                    'notes', 'note', 'summary', 'description',
                    'facilityDetails.notes', 'facilityDetails.note',
                    'facilityDetails.summary', 'facilityDetails.description',
                    'identification.notes'
                ]
            };

            const typeValue = getValueFromKeys(facility, facilityFieldKeys.type);
            const capacityValue = getValueFromKeys(facility, facilityFieldKeys.capacity);
            const genderValue = getValueFromKeys(facility, facilityFieldKeys.gender);

            const rawAgeRangeText = getValueFromKeys(facility, facilityFieldKeys.ageRangeText);
            const ageMinValue = getValueFromKeys(facility, facilityFieldKeys.ageMin);
            const ageMaxValue = getValueFromKeys(facility, facilityFieldKeys.ageMax);

            let ageDisplay = '';
            if (typeof rawAgeRangeText === 'string' && !isValueEmpty(rawAgeRangeText)) {
                ageDisplay = rawAgeRangeText;
            } else if (!isValueEmpty(ageMinValue) && !isValueEmpty(ageMaxValue)) {
                ageDisplay = `${ageMinValue}-${ageMaxValue}`;
            } else if (!isValueEmpty(ageMinValue)) {
                ageDisplay = `${ageMinValue}+`;
            } else if (!isValueEmpty(ageMaxValue)) {
                ageDisplay = `Up to ${ageMaxValue}`;
            }

            const typeFactNotes = consumeFieldNotesForKeys(fieldNotes, facilityFieldKeys.type, usedFieldNoteKeys);
            const ageFactNotes = collectUniqueTexts(
                consumeFieldNotesForKeys(fieldNotes, facilityFieldKeys.ageRangeText, usedFieldNoteKeys),
                consumeFieldNotesForKeys(fieldNotes, facilityFieldKeys.ageMin, usedFieldNoteKeys),
                consumeFieldNotesForKeys(fieldNotes, facilityFieldKeys.ageMax, usedFieldNoteKeys)
            );
            const genderFactNotes = consumeFieldNotesForKeys(fieldNotes, facilityFieldKeys.gender, usedFieldNoteKeys);
            const capacityFactNotes = consumeFieldNotesForKeys(fieldNotes, facilityFieldKeys.capacity, usedFieldNoteKeys);

            const factItems = [];
            if (!isValueEmpty(typeValue)) {
                factItems.push({ label: 'Type', value: escapeHtml(typeValue), note: typeFactNotes.join('; ') });
            }
            if (ageDisplay) {
                factItems.push({ label: 'Ages', value: escapeHtml(ageDisplay), note: ageFactNotes.join('; ') });
            }
            if (!isValueEmpty(genderValue)) {
                factItems.push({ label: 'Gender', value: escapeHtml(toTitleCase(genderValue)), note: genderFactNotes.join('; ') });
            }
            if (!isValueEmpty(capacityValue)) {
                factItems.push({ label: 'Capacity', value: escapeHtml(String(capacityValue)), note: capacityFactNotes.join('; ') });
            }

            // Licensing record and report count from inspection_facilities /
            // inspection_reports (attached as inspection_stats by the server,
            // see kop_attach_inspection_stats_to_projects in inc/database.php).
            const inspectionStats = (facility.inspection_stats && typeof facility.inspection_stats === 'object') ? facility.inspection_stats : null;
            if (inspectionStats) {
                const reportCount = Number(inspectionStats.report_count) || 0;
                const reportLinks = (Array.isArray(inspectionStats.reports_urls) ? inspectionStats.reports_urls : [])
                    .map((u, i) => `<a href="${escapeAttribute(u)}">${escapeHtml((inspectionStats.states || [])[i] || 'State')} reports</a>`);
                const reportValue = `${reportCount} on file${reportLinks.length ? ` &middot; ${reportLinks.join(' &middot; ')}` : ''}`;
                factItems.push({ label: 'Inspection reports', value: reportValue, note: '' });
                if (isValueEmpty(capacityValue) && !isValueEmpty(inspectionStats.bed_capacity)) {
                    factItems.push({ label: 'Licensed capacity', value: escapeHtml(String(inspectionStats.bed_capacity)), note: '' });
                }
                if (!isValueEmpty(inspectionStats.licensed_program_name)) {
                    const lpn = String(inspectionStats.licensed_program_name).trim();
                    factItems.push({ label: /^[\d\s-]+$/.test(lpn) ? 'License number' : 'Licensed program name', value: escapeHtml(lpn), note: '' });
                }
                if (!isValueEmpty(inspectionStats.executive_director)) {
                    factItems.push({ label: 'Executive director (licensing record)', value: escapeHtml(inspectionStats.executive_director), note: '' });
                }
                if (!isValueEmpty(inspectionStats.phone)) {
                    factItems.push({ label: 'Phone', value: escapeHtml(inspectionStats.phone), note: '' });
                }
                if (!isValueEmpty(inspectionStats.license_expiration)) {
                    factItems.push({ label: 'License expires', value: escapeHtml(inspectionStats.license_expiration), note: '' });
                }
                if (!isValueEmpty(inspectionStats.relicense_visit_date)) {
                    factItems.push({ label: 'Relicensing visit', value: escapeHtml(inspectionStats.relicense_visit_date), note: '' });
                }
                if (!isValueEmpty(inspectionStats.licensing_action)) {
                    factItems.push({ label: 'License status', value: escapeHtml(inspectionStats.licensing_action), note: '' });
                }
            }

            const factsHtml = factItems.length
                ? renderDetailSection(
                    'At a glance',
                    `<div class="facility-facts-grid">${
                        factItems.map(item => `
                            <div class="facility-fact">
                                <span class="facility-fact-label">${item.label}</span>
                                <span class="facility-fact-value">${item.value}</span>
                                ${item.note ? `<span class="facility-fact-note">${escapeHtml(item.note)}</span>` : ''}
                            </div>
                        `).join('')
                    }</div>`,
                    'facility-facts-section'
                )
                : '';

            const noteItems = collectUniqueTexts(
                getValueFromKeys(facility, facilityFieldKeys.notes),
                consumeFieldNotesForKeys(fieldNotes, facilityFieldKeys.notes, usedFieldNoteKeys)
            );

            const notesHtml = noteItems.length
                ? renderDetailSection(
                    'Notes',
                    `<div class="facility-note-list">${
                        noteItems.map(item => `<div class="facility-note-item">${escapeHtml(item)}</div>`).join('')
                    }</div>`,
                    'facility-notes-section'
                )
                : '';

            // Build other facility data
            let otherFacilityData = '';

            // Helper to render a single item (handles objects in arrays)
            const renderItemFac = (item) => {
                if (isValueEmpty(item)) return '';
                if (typeof item === 'boolean') return item ? 'Yes' : '';
                if (typeof item === 'string') {
                    // Double-check string isn't a placeholder 
                    if (isValueEmpty(item)) return '';
                    return escapeHtml(item);
                }
                if (typeof item === 'number') return escapeHtml(String(item));
                if (typeof item === 'object' && !Array.isArray(item)) {
                    // Handle clickable links in objects
                    if (item.url && typeof item.url === 'string' && (item.url.startsWith('http') || item.url.startsWith('/'))) {
                        const label = item.displayText || item.name || item.text || item.url;
                        return `<a href="${escapeAttribute(item.url)}" target="_blank" rel="noopener">${escapeHtml(label)}</a>`;
                    }

                    // For objects like {role: "", name: "Scott Hess"}, extract meaningful values
                    const parts = [];
                    Object.entries(item).forEach(([k, v]) => { 
                        if (!isValueEmpty(v)) {
                            // If key is 'name' or 'value', just use the value
                            if (k === 'name' || k === 'value' || k === 'text') {
                                parts.push(escapeHtml(v));     
                            } else if (k !== 'role' || v.trim()) {
                                // Include role only if non-empty
                                parts.push(escapeHtml(v));     
                            }
                        }
                    });
                    return parts.join(' - ');
                }
                return escapeHtml(String(item));
            };

            const suppressedFieldKeys = new Set([
                'identification.name', 'identification.currentName', 'identification.popularName', 'popularName',
                'name', 'programName', 'facilityName', 'title',
                'program_name', 'facility_name',
                'identification.otherNames', 'otherNames',
                'identification.pastNames', 'pastNames',
                'identification.formerNames', 'formerNames',
                'identification.currentOperator', 'currentOperator', 'current_operator',
                'identification.currentOwner', 'identification.currentOwners',
                'identification.current_owner', 'identification.current_owners',
                'identification.currentOwnership', 'identification.current_ownership',
                'currentOwner', 'currentOwners', 'current_owner', 'current_owners',
                'currentOwnership', 'current_ownership',
                'location', 'address', 'cityState', 'city_state',
                'fullAddress', 'full_address', 'city', 'state',
                'locationCity', 'location_city', 'locationState', 'location_state',
                'operatingPeriod.status', 'status',
                'yearsOfOperation', 'yearsActive', 'years_active',
                'operatingPeriod.yearsOfOperation',
                'operating_period_text', 'founded', 'yearFounded', 'opened',
                'startYear', 'year_founded', 'start_year',
                'operatingPeriod.startYear', 'operatingPeriod.start_year',
                'operatingPeriod.endYear', 'operatingPeriod.end_year',
                ...facilityFieldKeys.type,
                ...facilityFieldKeys.capacity,
                ...facilityFieldKeys.gender,
                ...facilityFieldKeys.ageRangeText,
                ...facilityFieldKeys.ageMin,
                ...facilityFieldKeys.ageMax,
                ...facilityFieldKeys.notes
            ]);

            const shouldSuppressFacilityField = key => {
                if (!key || typeof key !== 'string') return false;
                if (suppressedFieldKeys.has(key)) return true;
                const lower = key.toLowerCase();
                // Ownership keys are shown in header subtext; suppress every nested variant.
                if (/(^|\.)(current_?owners?|current_?owner|current_?ownership|previous_?owners?|previous_?owner|former_?owners?|former_?owner)$/.test(lower)) return true;
                // Broken-out address components duplicate the location in the header
                if (/(^|\.)address_?parts\./.test(lower)) return true;
                // Location-detail sub-fields that duplicate the header location
                if (/^(locationdetails|location_details)\.(city|state|country|zip|zip_?code|postal_?code|street|address|county|lat(itude)?|lng|long(itude)?)$/.test(lower)) return true;
                // Internal database identifiers, slugs, and timestamps.
                // documentFolderId is rendered as the Documents button, not a field.
                if (/(^|\.)(facility_?id|location_?id|referrer_?id|source_?project_?id|project_?id|post_?id|wp_?id|master_?id|row_?id|record_?id|parent_?id|document_?folder_?id|_?id|slug|guid|uuid|created_?at|updated_?at|modified_?at|date_?added|date_?modified|sort_?order)$/.test(lower)) return true;
                return false;
            };

            // Function to recursively render all fields from an object
            const renderAllObjectFieldsFac = (obj, prefix = '', depth = 0) => {
                if (!obj || typeof obj !== 'object' || depth > 3) return [];
                const fields = [];

                                                // Skip ONLY special handling keys.

                                                // We want everything else to show in details, even if it repeats header info (completeness > aesthetics)

                                                const skipFullKeys = [

                                                    'resources', // Handled separately

                                                    'fieldNotes', // Handled separately

                                                    'linked_news', // Rendered in the dedicated News section

                                                    'linked_lawsuits', // Rendered in the dedicated Lawsuits section

                                                    'memorials', // Rendered in the dedicated Deaths on record section

                                                    'inspection_stats', // Rendered in At a glance

                                                    'facility_id', // Internal identifier stamped on by the server

                                                    'research', // Tagged documents, rendered in the Documents section

                                                    'profile_url', // Link to the generated facility page, rendered in the summary

                                                    // Internal provenance recorded when a facility is aggregated
                                                    // into a location project (see api/save-master.php). The
                                                    // operator already shows in the header subtext.
                                                    'sourceOperator', 'source_operator',
                                                    'sourceProject', 'source_project',
                                                    'sourceProjectId', 'source_project_id',
                                                    'sourceCategory', 'source_category'

                                                ];

                Object.keys(obj).forEach(key => {
                    const fullKey = prefix ? `${prefix}.${key}` : key;
                    const value = obj[key];

                    // Skip keys already shown in header       
                    if (skipFullKeys.includes(fullKey)) return;

                    // Skip empty values (would show "None" or be blank)
                    if (isValueEmpty(value)) {
                        return;
                    }

                    if (Array.isArray(value)) {
                        if (value.length > 0 && !value.every(isValueEmpty)) {
                            const label = formatFieldLabel(fullKey);
                            fields.push({ key: fullKey, label, value: value, isList: true });
                        }
                    } else if (typeof value === 'object' && Object.keys(value).length > 0) {
                        // Recursively add nested object fields
                        fields.push(...renderAllObjectFieldsFac(value, fullKey, depth + 1));
                    } else if (typeof value === 'boolean') {   
                        // Only show boolean true values       
                        if (value) {
                             const label = formatFieldLabel(fullKey);
                             fields.push({ key: fullKey, label, value: 'Yes' });
                        }
                    } else {
                        const label = formatFieldLabel(fullKey);
                        const textValue = cleanText(value);
                        // Double-check: skip empty/placeholder values like "No", "None", etc.
                        if (textValue && !isValueEmpty(textValue)) {
                            fields.push({ key: fullKey, label, value: textValue });
                        }
                    }
                });

                return fields;
            };

            // Get all fields from the facility object
            const facilityFields = renderAllObjectFieldsFac(facility);

            facilityFields.forEach(field => {
                if (shouldSuppressFacilityField(field.key)) return;
                if (isValueEmpty(field.value)) return;
                if (isUsCountryField(field.key, field.value)) return;

                let renderedValue = '';
                let isMultiColumn = false;

                if (field.isList) {
                    const items = Array.isArray(field.value) ? field.value : [field.value];
                    const validItems = items.filter(i => !isValueEmpty(i));

                    if (!validItems.length) return;

                    // Mark lists (like Staff, Accreditations) as multi-column eligible
                    // if they have more than 1 item or are complex objects
                    if (validItems.length > 1 || typeof validItems[0] === 'object' || ['certifications', 'licensing', 'memberships'].some(k => field.key.toLowerCase().includes(k))) {
                        isMultiColumn = true;
                    }

                    // Check if items look like URLs
                    const isUrlList = validItems.some(item =>  
                        typeof item === 'string' && (item.startsWith('http://') || item.startsWith('https://'))
                    );

                    if (isUrlList) {
                        renderedValue = validItems.map(url => {
                            if (typeof url !== 'string') return '';
                            const safeUrl = escapeAttribute(url);
                            // Shorten displayed URL for readability
                            let displayUrl = url.replace(/^https?:\/\/(www\.)?/, '');
                            if (displayUrl.length > 50) displayUrl = displayUrl.substring(0, 47) + '...';
                            return safeUrl ? `<a href="${safeUrl}" target="_blank" rel="noopener">${escapeHtml(displayUrl)}</a>` : '';
                        }).filter(Boolean).join('<br>');       
                    } else {
                        // Use renderItemFac which handles objects properly
                        renderedValue = validItems.map(item => renderItemFac(item)).filter(Boolean).join(', ');

                        // Sentence-length entries (notes, past jobs) read as
                        // prose: one block per entry, spanning the full card.
                        if (isProseList(validItems)) {
                            isMultiColumn = true;
                            renderedValue = validItems.map(item => `<span class="field-prose-item">${renderItemFac(item)}</span>`).join('');
                        }

                        // If it's a list of objects rendered as strings, separate them clearly for grid
                         if (isMultiColumn && typeof validItems[0] === 'object') {
                             renderedValue = validItems.map(item => `<div class="list-item">${renderItemFac(item)}</div>`).join('');
                         }
                    }
                } else {
                    renderedValue = escapeHtml(field.value);
                    if (isProseList([field.value])) isMultiColumn = true;
                }

                if (!renderedValue || isValueEmpty(renderedValue)) return;

                const rowClass = isMultiColumn ? 'field-row full-width-grid' : 'field-row';

                if (field.label) {
                    otherFacilityData += `<div class="${rowClass}"><span class="field-label">${escapeHtml(field.label)}</span><span class="field-value">${renderedValue}</span></div>`;      
                    otherFacilityData += renderInlineFieldNotes(field.key, fieldNotes, usedFieldNoteKeys);
                } else {
                    otherFacilityData += `<div class="${rowClass}"><span class="field-value">${renderedValue}</span></div>`;  
                }
            });

            // Field notes attached to header-only or suppressed fields (name,
            // address, status, ownership, resources.*) never hit the inline
            // note renderer above — surface whatever wasn't consumed so no
            // saved note is silently dropped.
            const leftoverNoteRows = Object.keys(fieldNotes)
                .filter(key => !usedFieldNoteKeys.has(key))
                .map(key => {
                    const notes = getNotesForKey(fieldNotes, key);
                    if (!notes.length) return '';
                    return `<div class="field-row full-width-grid"><span class="field-label">${escapeHtml(formatFieldLabel(key))}</span><span class="field-value">${notes.map(note => escapeHtml(note)).join('; ')}</span></div>`;
                })
                .filter(Boolean)
                .join('');
            const fieldNotesSectionHtml = leftoverNoteRows
                ? renderDetailSection(
                    'Field notes',
                    `<div class="facility-detail-grid">${leftoverNoteRows}</div>`,
                    'facility-fieldnotes-section'
                )
                : '';

            // FileBird Document Matching — match this facility's program folder
            // (often a subfolder nested under its operator's parent folder).
            const documentsHtml = buildDocLibraryHtml(resolveDocFolder(
                facility && facility.documentFolderId,
                facilityHeaderRaw
            ));

            // Materials on file, from the shared catalog in
            // js/shared/facility-resources.js. Only materials we hold render --
            // the newsDetails / pressReleasesDetails textareas come through as
            // inline detail under their own item, and the free-text resource
            // notes box keeps its own row so nothing typed into the Resources
            // section is saved invisibly.
            let resourcesSectionHtml = '';
            if (facility.resources) {
                const holdingsHtml = resourceUi.renderChecklist(facility, { heading: '', showDetail: true });

                const resourceNotes = (Array.isArray(facility.resources.notes) ? facility.resources.notes : (facility.resources.notes ? [facility.resources.notes] : []))
                    .map(note => typeof note === 'string' ? cleanText(note) : (note && note.text ? cleanText(note.text) : ''))
                    .filter(note => note && !isValueEmpty(note));
                const notesHtml = resourceNotes.length > 0
                    ? `<div class="facility-detail-grid"><div class="field-row full-width-grid"><span class="field-label">Resource notes</span><span class="field-value">${resourceNotes.map(note => escapeHtml(note)).join('<br>')}</span></div></div>`
                    : '';

                if (holdingsHtml || notesHtml) {
                    resourcesSectionHtml = renderDetailSection(
                        'Materials on file',
                        holdingsHtml + notesHtml,
                        'facility-resources-section'
                    );
                }
            }

            const researchHtml = buildResearchListHtml(facility.research);
            const documentsSectionHtml = (documentsHtml || researchHtml)
                ? renderDetailSection(
                    'Documents',
                    researchHtml + (documentsHtml ? `<div class="facility-detail-grid">${documentsHtml}</div>` : ''),
                    'facility-documents-section'
                )
                : '';

            const additionalDetailsHtml = otherFacilityData
                ? renderDetailSection(
                    'More details',
                    `<div class="facility-detail-grid">${otherFacilityData}</div>`,
                    'facility-additional-section'
                )
                : '';

            // News section: server attaches linked_news[] to each nested facility
            // entry whose name matches a facilities_master row (see
            // kop_attach_linked_news_to_projects in inc/database.php).
            const linkedNews = Array.isArray(facility.linked_news) ? facility.linked_news : [];
            let newsSectionHtml = '';
            let latestNewsHtml = '';
            if (linkedNews.length > 0) {
                const formatDate = value => {
                    if (!value) return '';
                    const ts = Date.parse(value);
                    if (isNaN(ts)) return value;
                    return new Date(ts).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
                };

                // Most-recent item, shown on the card itself (before "Learn more").
                // linked_news arrives ordered newest-first from the server.
                const latest = linkedNews[0];
                const latestTitle = escapeHtml(latest.display_title || latest.article_title || '(untitled)');
                const latestTitleHtml = latest.article_url
                    ? `<a href="${escapeAttribute(newsHref(latest))}" target="_blank" rel="noopener" class="facility-latest-news-title">${latestTitle}</a>${newsArchiveHtml(latest)}`
                    : `<span class="facility-latest-news-title">${latestTitle}</span>`;
                const latestMeta = [];
                if (latest.publication_name) latestMeta.push(escapeHtml(latest.publication_name));
                if (latest.publication_date) latestMeta.push(escapeHtml(formatDate(latest.publication_date)));
                const moreCount = linkedNews.length - 1;
                latestNewsHtml = `<div class="facility-latest-news">
                        <span class="facility-latest-news-label">${kopIcon('newspaper')} Latest news</span>
                        ${latestTitleHtml}
                        ${latestMeta.length ? `<span class="facility-latest-news-meta">${latestMeta.join(' &middot; ')}</span>` : ''}
                        ${moreCount > 0 ? `<span class="facility-latest-news-more">+${moreCount} more below</span>` : ''}
                    </div>`;

                const itemsHtml = linkedNews.map(n => {
                    const title = escapeHtml(n.display_title || n.article_title || '(untitled)');
                    const titleHtml = n.article_url
                        ? `<a href="${escapeAttribute(newsHref(n))}" target="_blank" rel="noopener" class="facility-news-title">${title}</a>${newsArchiveHtml(n)}`
                        : `<span class="facility-news-title">${title}</span>`;
                    const metaParts = [];
                    if (n.publication_name) metaParts.push(escapeHtml(n.publication_name));
                    if (n.publication_date) metaParts.push(escapeHtml(formatDate(n.publication_date)));
                    const metaHtml = metaParts.length
                        ? `<div class="facility-news-meta">${metaParts.join(' &middot; ')}</div>`
                        : '';
                    return `<li class="facility-news-item">${titleHtml}${metaHtml}</li>`;
                }).join('');
                newsSectionHtml = renderDetailSection(
                    `News (${linkedNews.length})`,
                    `<ul class="facility-news-list">${itemsHtml}</ul>`,
                    'facility-news-section'
                );
            }

            // Lawsuits section + on-card strip, mirroring the news treatment.
            const facilityLawsuitBits = renderLawsuitBits(facility.linked_lawsuits);
            // Deaths on record, same treatment.
            const facilityMemorialBits = renderMemorialBits(facility.memorials);

            const listMeta = facilityListMeta(facility, operatorName);
            const facilityDatasetNameRaw = listMeta.name;
            const facilityDatasetName = escapeAttribute(facilityDatasetNameRaw);
            const facilitySearchText = escapeAttribute(listMeta.search);

            // Only render the "Learn more" disclosure when there's actually
            // expanded content — otherwise empty facility cards show a button
            // that opens to nothing.
            const facilityExtraContent = [
                factsHtml,
                notesHtml,
                newsSectionHtml,
                facilityLawsuitBits.section,
                facilityMemorialBits.section,
                resourcesSectionHtml,
                documentsSectionHtml,
                additionalDetailsHtml,
                fieldNotesSectionHtml
            ].join('');
            const hasExtraContent = facilityExtraContent.trim() !== '';

            const facilityDetailsHtml = hasExtraContent
                ? `<div class="facility-details">
                        <details class="facility-expanded-info">
                            <summary><span class="closed-text">+ Learn more</span><span class="open-text">- Collapse details</span></summary>
                            <template class="facility-extra-template">${facilityExtraContent}</template>
                            <div class="facility-extra-content"></div>
                        </details>
                    </div>`
                : '';

            html += `<div class="facility-card status-${statusClass}" data-facility="${facilityDatasetName}" data-search="${facilitySearchText}" data-status="${statusClass}" data-has-violations="${facilityHasViolationsFlag(facility) ? '1' : '0'}" data-report-count="${facilityInspectionReportCount(facility)}" data-kop-bug-feature="program-index/facility-card" data-kop-bug-label="Facility: ${facilityDatasetName}">
                    <div class="facility-summary">
                        <h3 class="facility-name">${facilityHeader}</h3>
                        ${otherNamesHtml}
                        ${facilityLocation ? `<p class="facility-location">${facilityLocation}</p>` : ''}
                        ${yearRange ? `<p class="facility-years">${yearRange}</p>` : ''}
                        ${hasStatus ? `<p class="facility-status">
                            <span class="status-badge status-${statusClass}">${statusLabel}</span>
                        </p>` : ''}
                        ${facility.profile_url ? `<p class="facility-profile-link"><a href="${escapeAttribute(facility.profile_url)}">Full profile</a></p>` : ''}
                    </div>
                    ${latestNewsHtml}
                    ${facilityLawsuitBits.strip}
                    ${facilityMemorialBits.strip}
                    ${facilityDetailsHtml}
                    <div class="kop-submit-info-row"><button type="button" class="kop-submit-info-btn" data-kop-submit-type="facility" data-kop-submit-name="${escapeAttribute(facilityDatasetNameRaw || '')}">Submit info</button></div>
                </div>`;
        });

        html += '</div>';
        return html;
    };

    // The closed sections. Each company's entry in directorySections carries
    // what filterFacilities reads and what ensureOperatorBody needs to build
    // its contents later (data-section is the index).
    directorySections = [];
    operatorGroups.forEach(operatorGroup => {
        const sectionIndex = directorySections.length;
        const listed = renderOperator(operatorGroup, 'list', sectionIndex);
        if (!listed) return;
        directorySections.push({
            key: operatorGroup.key || '',
            group: operatorGroup,
            facilities: listed.facilities,
            toGroup: project => projectToGroup(project, operatorGroup.key, selfMergeMap(project)),
            renderBody: group => renderOperator(group, 'body', sectionIndex),
            body: null
        });
        html += listed.html;
    });

    // The Alternate names table, below the companies: every past and other
    // name of a program or company, the name it goes by now and its company.
    // Names that are a company's own name are skipped (its section covers them).
    const seenAliasKeys = new Set();
    // Admins (js/inline-edit.js loaded) tick duplicate names of one record and
    // fold them into one (inc/directory-names.php), and get "Edit names".
    const canEditNames = !!window.KOP_INLINE_EDIT;
    let aliasRowsHtml = '';
    let aliasRowCount = 0;
    // Every company on file, for the "Run by then" box (name -> id).
    const altCompanies = new Map();
    if (facilitiesData && facilitiesData.projects) {
        Object.values(facilitiesData.projects).forEach(project => {
            if (!project || !isOperatorCategory(project)) return;
            const data = project.data || {};
            const op = data.operator || {};
            const opName = cleanText(op.name) || cleanText(op.currentName) || cleanText(project.name);
            if (opName && project.id && !altCompanies.has(opName)) altCompanies.set(opName, Number(project.id));
        });
    }
    window.kopAltCompanies = altCompanies;
    aliasEntries.forEach(entry => {
        const aliasKey = normalizeTextKey(entry.alias);
        if (!aliasKey || renderedOperatorKeys.has(aliasKey)) return;
        const dedupeKey = aliasKey + '→' + normalizeTextKey(entry.target) + '→' + normalizeTextKey(entry.facility);
        if (seenAliasKeys.has(dedupeKey)) return;
        seenAliasKeys.add(dedupeKey);
        aliasRowCount += 1;

        const showFacility = entry.facility
            && normalizeTextKey(entry.facility) !== normalizeTextKey(entry.target);
        const nowName = showFacility ? entry.facility : entry.target;
        const pastOperators = Array.isArray(entry.pastOperators) ? entry.pastOperators : [];
        const record = entry.edit ? entry.edit.replace(/:names$/, '') : '';

        aliasRowsHtml += `<tr class="kop-altname-row" data-alias="${escapeAttribute(entry.alias)}"
                data-alias-target="${escapeAttribute(entry.target)}"
                data-alias-facility="${escapeAttribute(showFacility ? entry.facility : '')}"
                data-alias-operators="${escapeAttribute(pastOperators.join(' | '))}"
                data-record="${escapeAttribute(record)}">
                ${canEditNames ? `<td class="kop-altname-pick">${record ? `<input type="checkbox" aria-label="Pick ${escapeAttribute(entry.alias)}">` : ''}</td>` : ''}
                <td class="kop-altname-name">${escapeHtml(entry.alias)}</td>
                <td class="kop-altname-now"><button type="button" class="kop-altname-go">${escapeHtml(nowName)}</button></td>
                <td class="kop-altname-company">${escapeHtml(entry.target)}${pastOperators.length ? `<span class="kop-altname-past">earlier: ${escapeHtml(pastOperators.join(', '))}</span>` : ''}</td>
                <td class="kop-altname-then" data-fid="${entry.fid || ''}" data-then="${escapeAttribute(entry.era ? entry.era.label : '')}" data-op="${escapeAttribute(entry.era ? entry.era.operator || '' : '')}" data-start="${entry.era && entry.era.start ? entry.era.start : ''}" data-end="${entry.era && entry.era.end ? entry.era.end : ''}">${altThenCell(entry.era, canEditNames && entry.fid)}</td>
                ${canEditNames ? `<td class="kop-altname-edit">${entry.edit ? `<button type="button" class="kop-altname-editbtn" data-kop-edit-open="${escapeAttribute(entry.edit)}">Edit names</button>` : ''}</td>` : ''}
            </tr>`;
    });

    html += '</div>';
    if (aliasRowCount) {
        const sortHead = (key, label) => `<th scope="col" aria-sort="${key === 'alias' ? 'ascending' : 'none'}"><button type="button" class="kop-altnames-sort" data-sort="${key}">${label}<span class="kop-altnames-arrow" aria-hidden="true"></span></button></th>`;
        html += `<section class="kop-altnames" id="kop-altnames" aria-labelledby="kop-altnames-title">
                <h2 id="kop-altnames-title">Alternate names</h2>
                <p class="kop-altnames-intro">Earlier and other names of the programs and companies above: the name each goes by now, the company it is listed under, and the company that ran it under the earlier name, where known. Click a heading to sort; click a name now in use to open it.</p>
                ${canEditNames ? `<div class="kop-altnames-bar" hidden>
                    <span class="kop-altnames-count"></span>
                    <button type="button" class="kop-altnames-fold">Fold into one name</button>
                    <button type="button" class="kop-altnames-clear">Untick all</button>
                    <div class="kop-altnames-panel" hidden></div>
                </div>
                <p class="kop-altnames-notice" role="status" hidden></p>` : ''}
                <div class="kop-altnames-scroll">
                <table class="kop-altnames-table">
                    <thead><tr>
                        ${canEditNames ? '<th scope="col"><span class="screen-reader-text">Pick</span></th>' : ''}
                        ${sortHead('alias', 'Alternate name')}
                        ${sortHead('now', 'Name now')}
                        ${sortHead('company', 'Listed under')}
                        ${sortHead('then', 'Run by then')}
                        ${canEditNames ? '<th scope="col"><span class="screen-reader-text">Edit</span></th>' : ''}
                    </tr></thead>
                    <tbody>${aliasRowsHtml}</tbody>
                </table>
                </div>
                <p class="kop-altnames-none" hidden>No alternate names match.</p>
                ${canEditNames ? `<datalist id="kop-altnames-companies">${Array.from(altCompanies.keys()).sort(compareDisplayText).map(n => `<option value="${escapeAttribute(n)}"></option>`).join('')}</datalist>` : ''}
            </section>`;
    }
        container.innerHTML = html;

        setupAlternateNames(container);

        if (container.dataset.lazySectionsBound !== 'true') {
            container.dataset.lazySectionsBound = 'true';
            // toggle does not bubble; a capturing listener still sees it.
            container.addEventListener('toggle', event => {
                const section = event.target;
                if (section && section.open && section.matches && section.matches('details.operator-section[data-section]')) {
                    ensureOperatorBody(section);
                }
            }, true);
        }

        if (container.dataset.lazyDetailsBound !== 'true') {
            container.dataset.lazyDetailsBound = 'true';
            container.addEventListener('click', event => {
                const summary = event.target && event.target.closest
                    ? event.target.closest('.facility-expanded-info > summary')
                    : null;
                if (!summary || !container.contains(summary)) return;

                window.requestAnimationFrame(() => {
                    const details = summary.parentElement;
                    if (details && details.open) hydrateFacilityDetails(details);
                });
            });
        }

        // Store data globally for filtering
    window.facilitiesData = facilitiesData;
}


// The "Run by then" cell: the company and years set for a name, and for
// admins the button that sets them (setupAlternateNames).
function altThenCell(era, canEdit) {
    const esc = value => String(value == null ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const label = era && era.label ? `<span class="kop-altname-then-label">${esc(era.label)}</span>` : '';
    const button = canEdit ? `<button type="button" class="kop-altname-setera">${label ? 'Change' : 'Set company'}</button>` : '';
    return label + button;
}

// The Alternate names table (built by displayFacilities): sorting by a
// heading, the jump to the record a name belongs to, and for admins the
// fold of duplicate names (inc/directory-names.php).
function setupAlternateNames(container) {
    const section = container.querySelector('.kop-altnames');
    if (!section) return;
    const tbody = section.querySelector('tbody');
    const rowText = (row, key) => {
        if (key === 'now') return row.dataset.aliasFacility || row.dataset.aliasTarget || '';
        if (key === 'company') return (row.dataset.aliasTarget || '') + ' ' + (row.dataset.aliasFacility || '');
        if (key === 'then') {
            const cell = row.querySelector('.kop-altname-then');
            // Rows with nothing set go last either way.
            return cell && cell.dataset.then ? cell.dataset.then : (sortDir > 0 ? '\uffff' : '');
        }
        return row.dataset.alias || '';
    };
    const compare = (a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
    let sortKey = 'alias';
    let sortDir = 1;
    const sortRows = () => {
        const rows = Array.from(tbody.rows);
        rows.sort((a, b) => sortDir * (compare(rowText(a, sortKey), rowText(b, sortKey)) || compare(rowText(a, 'alias'), rowText(b, 'alias'))));
        rows.forEach(row => tbody.appendChild(row));
        section.querySelectorAll('th[aria-sort]').forEach(th => {
            const on = th.querySelector('[data-sort]').dataset.sort === sortKey;
            th.setAttribute('aria-sort', on ? (sortDir > 0 ? 'ascending' : 'descending') : 'none');
        });
    };
    section.querySelectorAll('.kop-altnames-sort').forEach(btn => {
        btn.addEventListener('click', () => {
            if (sortKey === btn.dataset.sort) sortDir = -sortDir;
            else { sortKey = btn.dataset.sort; sortDir = 1; }
            sortRows();
        });
    });
    sortRows();

    // A name now in use opens its company and scrolls to the program's card.
    tbody.addEventListener('click', event => {
        const go = event.target.closest && event.target.closest('.kop-altname-go');
        if (!go) return;
        const row = go.closest('tr');
        const targetName = row.dataset.aliasTarget || '';
        const facilityName = row.dataset.aliasFacility || '';
        let target = null;
        document.querySelectorAll('#facilities-container .operator-section').forEach(sec => {
            if (!target && sec.dataset.operator === targetName) target = sec;
        });
        if (!target) return;
        target.style.display = 'block';
        target.open = true;
        const jump = () => {
            let scrollEl = target;
            if (facilityName) {
                target.querySelectorAll('.facility-card').forEach(card => {
                    if (scrollEl === target && card.dataset.facility === facilityName) {
                        card.style.display = 'block';
                        scrollEl = card;
                    }
                });
            }
            scrollEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            scrollEl.classList.add('alias-jump-highlight');
            setTimeout(() => scrollEl.classList.remove('alias-jump-highlight'), 2200);
        };
        ensureOperatorBody(target).then(jump, jump);
    });

    const bar = section.querySelector('.kop-altnames-bar');
    if (!bar || !window.KOP_INLINE_EDIT) return;
    const panel = bar.querySelector('.kop-altnames-panel');
    const notice = section.querySelector('.kop-altnames-notice');
    const esc = value => String(value == null ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const picked = () => Array.from(tbody.querySelectorAll('.kop-altname-pick input:checked')).map(box => box.closest('tr'));
    const say = html => { notice.innerHTML = html; notice.hidden = !html; };
    const post = (path, body) => fetch(getRestBase() + 'directory-names/' + path, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.KOP_INLINE_EDIT.nonce || '' },
        body: JSON.stringify(body)
    }).then(r => r.json().then(data => {
        if (!r.ok) throw new Error((data && data.message) || ('HTTP ' + r.status));
        return data;
    }));
    // "Run by then": the company that ran the program under this name, and its years (inc/name-eras.php).
    const companies = window.kopAltCompanies || new Map();
    const setEraCells = (fid, alias, era) => {
        Array.from(tbody.rows).forEach(row => {
            const cell = row.querySelector('.kop-altname-then');
            if (!cell || cell.dataset.fid !== String(fid) || row.dataset.alias !== alias) return;
            cell.dataset.then = era && era.label ? era.label : '';
            cell.dataset.op = era && era.operator ? era.operator : '';
            cell.dataset.start = era && era.start ? era.start : '';
            cell.dataset.end = era && era.end ? era.end : '';
            cell.innerHTML = altThenCell(era, true);
        });
    };
    tbody.addEventListener('click', event => {
        const set = event.target.closest && event.target.closest('.kop-altname-setera');
        if (!set) return;
        const cell = set.closest('.kop-altname-then');
        const row = cell.closest('tr');
        if (cell.querySelector('.kop-altname-eraform')) return;
        const was = cell.innerHTML;
        const label = cell.dataset.then || '';
        cell.innerHTML = `<div class="kop-altname-eraform">
                <label>Company<input type="text" class="kop-altname-era-op" list="kop-altnames-companies" value="${esc(cell.dataset.op || '')}" placeholder="Pick or type a company"></label>
                <div class="kop-altname-era-years">
                    <label>From<input type="text" inputmode="numeric" maxlength="4" class="kop-altname-era-start" value="${esc(cell.dataset.start || '')}"></label>
                    <label>To<input type="text" inputmode="numeric" maxlength="4" class="kop-altname-era-end" value="${esc(cell.dataset.end || '')}"></label>
                </div>
                <div class="kop-altname-era-buttons">
                    <button type="button" class="kop-altname-era-save">Save</button>
                    ${label ? '<button type="button" class="kop-altname-era-clear">Clear</button>' : ''}
                    <button type="button" class="kop-altname-era-cancel">Cancel</button>
                </div>
            </div>`;
        const form = cell.querySelector('.kop-altname-eraform');
        form.querySelector('.kop-altname-era-op').focus();
        // Every row of this record and name (a program listed under two companies has two).
        const show = era => setEraCells(cell.dataset.fid, row.dataset.alias, era);
        const send = clear => {
            const op = clear ? '' : form.querySelector('.kop-altname-era-op').value.trim();
            const body = {
                facility_id: Number(cell.dataset.fid),
                name: row.dataset.alias,
                operator: op,
                operator_id: op && companies.has(op) ? companies.get(op) : 0,
                start: clear ? '' : form.querySelector('.kop-altname-era-start').value.trim(),
                end: clear ? '' : form.querySelector('.kop-altname-era-end').value.trim()
            };
            form.querySelectorAll('button').forEach(b => { b.disabled = true; });
            fetch(getRestBase() + 'name-eras/save', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.KOP_INLINE_EDIT.nonce || '' },
                body: JSON.stringify(body)
            }).then(r => r.json().then(data => {
                if (!r.ok) throw new Error((data && data.message) || ('HTTP ' + r.status));
                return data;
            })).then(data => {
                show(data.era);
                say(esc(data.message || 'Saved.') + (data.token ? ' <button type="button" class="kop-altnames-undo" data-kind="era" data-token="' + esc(data.token) + '" data-row-fid="' + esc(cell.dataset.fid) + '" data-row-name="' + esc(row.dataset.alias) + '">Undo</button>' : ''));
            }).catch(error => {
                form.querySelectorAll('button').forEach(b => { b.disabled = false; });
                say('Not saved: ' + esc(error.message));
            });
        };
        form.querySelector('.kop-altname-era-save').addEventListener('click', () => send(false));
        const clearBtn = form.querySelector('.kop-altname-era-clear');
        if (clearBtn) clearBtn.addEventListener('click', () => send(true));
        form.querySelector('.kop-altname-era-cancel').addEventListener('click', () => { cell.innerHTML = was; });
        form.addEventListener('keydown', e => {
            if (e.key === 'Enter') { e.preventDefault(); send(false); }
            if (e.key === 'Escape') { e.preventDefault(); cell.innerHTML = was; }
        });
    });

    const updateBar = () => {
        const rows = picked();
        bar.hidden = rows.length === 0;
        bar.querySelector('.kop-altnames-count').textContent = rows.length + (rows.length === 1 ? ' name ticked' : ' names ticked');
        bar.querySelector('.kop-altnames-fold').disabled = rows.length < 2;
        panel.hidden = true;
    };
    tbody.addEventListener('change', event => {
        if (event.target.matches('.kop-altname-pick input')) updateBar();
    });
    bar.querySelector('.kop-altnames-clear').addEventListener('click', () => {
        tbody.querySelectorAll('.kop-altname-pick input:checked').forEach(box => { box.checked = false; });
        updateBar();
    });
    bar.querySelector('.kop-altnames-fold').addEventListener('click', () => {
        const rows = picked();
        const records = Array.from(new Set(rows.map(row => row.dataset.record)));
        if (records.length > 1) {
            const now = Array.from(new Set(rows.map(row => row.dataset.aliasFacility || row.dataset.aliasTarget)));
            panel.innerHTML = '<p>Only names of one program or company fold together. These belong to: ' + now.map(esc).join('; ') + '.</p>';
            panel.hidden = false;
            return;
        }
        // A program under two companies has a row under each: one name, listed once.
        const nameKey = name => String(name || '').replace(/\s+/g, ' ').trim().toLowerCase();
        const names = [];
        rows.forEach(row => {
            if (!names.some(name => nameKey(name) === nameKey(row.dataset.alias))) names.push(row.dataset.alias);
        });
        if (names.length < 2) {
            panel.innerHTML = '<p>These rows are one name (the program is listed under more than one company). Tick two different names.</p>';
            panel.hidden = false;
            return;
        }
        panel.innerHTML = '<fieldset><legend>Keep which name?</legend>'
            + names.map((name, i) => '<label><input type="radio" name="kop-altnames-keep" value="' + i + '"' + (i === 0 ? ' checked' : '') + '> ' + esc(name) + '</label>').join('')
            + '</fieldset>'
            + '<label class="kop-altnames-keepas">Keep it as (change the wording if you like)<input type="text" value="' + esc(names[0]) + '"></label>'
            + '<p class="kop-altnames-help">The other ticked names are taken off the record. Undo puts them back.</p>'
            + '<button type="button" class="kop-altnames-go">Fold</button> <button type="button" class="kop-altnames-cancel">Cancel</button>';
        panel.hidden = false;
        const keepAs = panel.querySelector('.kop-altnames-keepas input');
        panel.querySelectorAll('input[name="kop-altnames-keep"]').forEach(radio => {
            radio.addEventListener('change', () => { keepAs.value = names[Number(radio.value)]; });
        });
        panel.querySelector('.kop-altnames-cancel').addEventListener('click', () => { panel.hidden = true; });
        panel.querySelector('.kop-altnames-go').addEventListener('click', event => {
            const btn = event.currentTarget;
            const checked = panel.querySelector('input[name="kop-altnames-keep"]:checked');
            const keepIndex = checked ? Number(checked.value) : 0;
            const keep = names[keepIndex];
            btn.disabled = true;
            btn.textContent = 'Folding...';
            post('fold', { ref: records[0], keep, keep_as: keepAs.value, remove: names.filter((n, i) => i !== keepIndex) })
                .then(data => {
                    // Every row of this record, under each company it is listed under.
                    const kept = keepAs.value.trim() || keep;
                    const dropped = new Set(names.filter((n, i) => i !== keepIndex).map(nameKey));
                    Array.from(tbody.rows).filter(row => row.dataset.record === records[0]).forEach(row => {
                        const key = nameKey(row.dataset.alias);
                        if (dropped.has(key) && key !== nameKey(kept)) {
                            row.remove();
                        } else if (key === nameKey(keep) || key === nameKey(kept)) {
                            row.dataset.alias = kept;
                            row.querySelector('.kop-altname-name').textContent = kept;
                            const box = row.querySelector('.kop-altname-pick input');
                            if (box) box.checked = false;
                        }
                    });
                    updateBar();
                    say(esc(data.message || 'Folded.') + (data.token ? ' <button type="button" class="kop-altnames-undo" data-token="' + esc(data.token) + '">Undo</button>' : ''));
                })
                .catch(error => {
                    btn.disabled = false;
                    btn.textContent = 'Fold';
                    say('Not folded: ' + esc(error.message));
                });
        });
    });
    notice.addEventListener('click', event => {
        const undo = event.target.closest && event.target.closest('.kop-altnames-undo');
        if (!undo) return;
        undo.disabled = true;
        if (undo.dataset.kind === 'era') {
            fetch(getRestBase() + 'name-eras/undo', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.KOP_INLINE_EDIT.nonce || '' },
                body: JSON.stringify({ token: undo.dataset.token })
            }).then(r => r.json().then(data => {
                if (!r.ok) throw new Error((data && data.message) || ('HTTP ' + r.status));
                return data;
            })).then(data => {
                setEraCells(undo.dataset.rowFid, undo.dataset.rowName, data.era);
                say(esc(data.message || 'Undone.'));
            }).catch(error => {
                undo.disabled = false;
                say('Not undone: ' + esc(error.message));
            });
            return;
        }
        post('undo', { token: undo.dataset.token })
            .then(data => {
                say(esc(data.message || 'Undone.') + ' Reloading...');
                setTimeout(() => window.location.reload(), 800);
            })
            .catch(error => {
                undo.disabled = false;
                say('Not undone: ' + esc(error.message));
            });
    });
}

// Word-by-word matching for the directory's search boxes, the same rules as
// kop_v2_search_words() in inc/facility-v2-readers.php: a search of two or
// more words finds text that has every word, in any order, each at the start
// of a word ("ohio wilderness camp" finds "Ohio Wilderness Boys Camp").
function directorySearchTokens(text) {
    return String(text || '').toLowerCase()
        .replace(/['\u2018\u2019.]/g, '')
        .replace(/\s*&\s*/g, ' and ')
        .split(/[^\p{L}\p{N}]+/u)
        .filter(Boolean);
}
function directorySearchWords(term) {
    return Array.from(new Set(directorySearchTokens(term).filter(w => w.length >= 2 && w !== 'the')));
}
function directoryWordHay(text) {
    return ' ' + directorySearchTokens(text).join(' ') + ' ';
}
// term: the lower-cased search; words: directorySearchWords(term); hay: a
// directoryWordHay() of the text, or a function that makes one when needed.
function directoryTextMatches(text, term, words, hay) {
    if (!term) return true;
    if (String(text || '').toLowerCase().includes(term)) return true;
    if (words.length < 2) return false;
    const h = typeof hay === 'function' ? hay() : (hay || directoryWordHay(text));
    return words.every(w => h.includes(' ' + w));
}
window.kopDirectoryTextMatches = directoryTextMatches;
window.kopDirectorySearchWords = directorySearchWords;

// Close spellings (fuzzy search) for the directory's search boxes, the same
// rules as kop_v2_search_word_cost() / kop_v2_search_close_cost() /
// kop_v2_search_close_hits() in inc/facility-v2-readers.php. Offered as
// "Did you mean" buttons only when a search finds fewer than 3 facilities,
// so a search that works is never padded with near misses.
function directoryLevenshtein(a, b) {
    let prev = Array.from({ length: b.length + 1 }, (_, j) => j);
    for (let i = 1; i <= a.length; i++) {
        const cur = [i];
        for (let j = 1; j <= b.length; j++) {
            cur[j] = Math.min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
        }
        prev = cur;
    }
    return prev[b.length];
}
// Letters a typed word is off from the nearest token, 0 when a token starts
// with it, null when none is close: none allowed under 4 letters, 1 for 4 to
// 7, 2 for 8+; a swap of two letters side by side counts as one; the first
// letter must be right under 6 letters; a 5+ letter word is also compared
// with the start of a longer word.
function directoryWordCost(w, tokens) {
    const wl = w.length;
    const allowed = wl < 4 ? 0 : (wl < 8 ? 1 : 2);
    let best = null;
    for (const t of tokens) {
        if (t.startsWith(w)) return 0;
        if (!allowed) continue;
        if (wl < 6 && t[0] !== w[0]) continue;
        const tries = [];
        if (Math.abs(t.length - wl) <= allowed) tries.push(t);
        if (wl >= 5 && t.length > wl) tries.push(t.slice(0, wl));
        for (const u of tries) {
            let d = directoryLevenshtein(w, u);
            if (d === 2 && u.length === wl) {
                const diff = [];
                for (let i = 0; i < wl && diff.length <= 2; i++) if (w[i] !== u[i]) diff.push(i);
                if (diff.length === 2 && diff[1] === diff[0] + 1
                    && w[diff[0]] === u[diff[1]] && w[diff[1]] === u[diff[0]]) d = 1;
            }
            if (d <= allowed && (best === null || d < best)) best = d;
        }
    }
    return best;
}
// Letters off in all for every typed word, or null. Needs a 5+ letter word
// for a one-word search, a 4+ letter word otherwise. Two words of the name
// run together count as one ("turnabout" finds "Turn-About").
function directoryCloseCost(words, tokens, extra) {
    if (!words.length) return null;
    const longest = Math.max(...words.map(w => w.length));
    if (longest < (words.length === 1 ? 5 : 4)) return null;
    const all = tokens.concat(extra || []);
    for (let i = 1; i < tokens.length; i++) all.push(tokens[i - 1] + tokens[i]);
    let sum = 0;
    for (const w of words) {
        const c = directoryWordCost(w, all);
        if (c === null) return null;
        sum += c;
    }
    return sum;
}
// entries: [{key, label, tokens, extra}]; returns up to max labels, the
// closest only (one letter more while fewer than 3 are that close), then
// the names with the fewest extra words.
function directoryCloseMatches(term, entries, max) {
    const words = directorySearchWords(term);
    if (!words.length) return [];
    const found = new Map();
    entries.forEach(e => {
        const cost = directoryCloseCost(words, e.tokens, e.extra);
        if (cost === null) return;
        const had = found.get(e.key);
        if (!had || cost < had.cost) found.set(e.key, { label: e.label, cost, extra: Math.max(0, e.tokens.length - words.length) });
    });
    const list = Array.from(found.values()).sort((a, b) => a.cost - b.cost || a.extra - b.extra || compareText(a.label, b.label));
    if (!list.length) return [];
    const best = list[0].cost;
    const cut = list.filter(f => f.cost === best).length >= 3 ? best : best + 1;
    return list.filter(f => f.cost <= cut).slice(0, max || 5).map(f => f.label);
}
function compareText(a, b) {
    return String(a).localeCompare(String(b), undefined, { sensitivity: 'base' });
}
// A "Did you mean:" line of buttons in note; a press puts the name in input
// and runs its search.
function directoryCloseLine(note, names, input) {
    if (!names.length) return;
    const line = document.createElement('span');
    line.className = 'kop-dir-close';
    line.appendChild(document.createTextNode('Did you mean: '));
    names.forEach(name => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'kop-dir-company-note-go kop-dir-close-pick';
        b.textContent = name;
        b.addEventListener('click', () => {
            if (!input) return;
            input.value = name;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.focus();
        });
        line.appendChild(b);
    });
    note.appendChild(line);
}
window.kopDirectoryCloseMatches = directoryCloseMatches;
window.kopDirectoryCloseLine = directoryCloseLine;
window.kopDirectorySearchTokens = directorySearchTokens;

function filterFacilities() {
    const searchInput = document.getElementById('searchInput');
    const searchTerm = searchInput ? searchInput.value.trim().toLowerCase() : '';
    const searchWords = directorySearchWords(searchTerm);
    const statusFilterSelect = document.getElementById('statusFilter');
    const statusFilter = statusFilterSelect ? statusFilterSelect.value : '';
    const letterFilter = (window.currentLetterFilter || '').toLowerCase();
    // "Violations Only" in the sort dropdown is a filter: keep only facilities
    // flagged resources.hasViolations (data-has-violations stamped at render).
    const sortSelect = document.getElementById('sortBy');
    const violationsOnly = !!sortSelect && sortSelect.value === 'violations-only';

    const operatorSections = document.querySelectorAll('#facilities-container .operator-section');
    let shownSections = 0;
    let shownFacilities = 0;
    const shownNames = new Set();

    operatorSections.forEach(section => {
        const operatorName = (section.dataset.operatorShown || section.dataset.operator).toLowerCase();

        // Includes the organization's alternate/past names, not just the
        // display name, so old org names still match.
        const operatorSearch = (section.dataset.operatorSearch || section.dataset.operator || '').toLowerCase();
        const entry = directorySections[Number(section.dataset.section)];
        const facilities = entry ? entry.facilities : [];

        // Alphabet filter matches on the FIRST letter of the operator name —
        // substring matching showed every record merely containing the letter.
        const matchesLetter = !letterFilter || operatorName.startsWith(letterFilter);

        // Matched on the list's facts, so a section whose cards are not built
        // yet filters the same as an open one.
        const visibleNames = new Set();
        facilities.forEach(facility => {
            const facilityText = facility.searchLower || (facility.searchLower = facility.search.toLowerCase());
            const matchesSearch = operatorSearch.includes(searchTerm) || facilityText.includes(searchTerm)
                || directoryTextMatches(operatorSearch + ' | ' + facilityText, searchTerm, searchWords,
                    () => facility.searchHay || (facility.searchHay = directoryWordHay(operatorSearch + ' | ' + facilityText)));
            const matchesStatus = !statusFilter || facility.status === statusFilter;
            const matchesViolations = !violationsOnly || facility.violations;
            if (matchesLetter && matchesSearch && matchesStatus && matchesViolations) {
                visibleNames.add(facility.name);
                shownNames.add(facility.name);
            }
        });

        section.querySelectorAll('.facility-card').forEach(card => {
            card.style.display = visibleNames.has(card.dataset.facility || '') ? 'block' : 'none';
        });

        // Hide operator section if no facilities match
        section.style.display = visibleNames.size > 0 ? 'block' : 'none';
        if (visibleNames.size > 0) shownSections += 1;
        shownFacilities += visibleNames.size;
    });
    updateCompanyTabSearchNote(searchTerm, shownSections, shownFacilities, shownNames);

    // The Alternate names table: the same search and letter (on the old
    // name); hidden under a status or violations filter.
    const altSection = document.querySelector('#facilities-container .kop-altnames');
    if (altSection) {
        let shown = 0;
        altSection.querySelectorAll('tbody tr').forEach(row => {
            const alias = (row.dataset.alias || '').toLowerCase();
            const text = (alias + ' ' + (row.dataset.aliasTarget || '') + ' ' + (row.dataset.aliasFacility || '') + ' '
                + (row.dataset.aliasOperators || '')).toLowerCase();
            const show = (!letterFilter || alias.startsWith(letterFilter)) && directoryTextMatches(text, searchTerm, searchWords);
            row.hidden = !show;
            if (show) shown += 1;
        });
        altSection.hidden = !!statusFilter || violationsOnly;
        const none = altSection.querySelector('.kop-altnames-none');
        if (none) none.hidden = shown > 0;
    }
}


// This tab lists facilities under their parent company only, so a facility
// with no company on record is not in it (it is in the By location tab).
// While a search is typed, a line under the controls says so and opens the
// same search there; with no match here it says that first.
function updateCompanyTabSearchNote(searchTerm, shownSections, shownFacilities, shownNames) {
    const controls = document.querySelector('#kop-dir-panel-company .controls');
    if (!controls) return;
    let note = document.getElementById('kop-dir-company-note');
    if (!searchTerm) {
        if (note) note.hidden = true;
        return;
    }
    if (!note) {
        note = document.createElement('p');
        note.id = 'kop-dir-company-note';
        note.className = 'kop-dir-company-note';
        note.setAttribute('role', 'status');
        controls.insertAdjacentElement('afterend', note);
    }
    note.hidden = false;
    note.innerHTML = (shownSections > 0
        ? 'Not here? This tab lists facilities under their parent company, so facilities with no known company are only in the By location tab. '
        : 'No facility under a known parent company matches. Facilities with no known company are only in the By location tab. ')
        + '<button type="button" class="kop-dir-company-note-go">Search by location</button>';
    note.querySelector('.kop-dir-company-note-go').addEventListener('click', () => {
        const locInput = document.getElementById('loc-searchInput');
        if (locInput) locInput.value = (document.getElementById('searchInput') || {}).value || '';
        const tab = document.getElementById('kop-dir-tab-location');
        if (tab) tab.click();
        if (locInput) locInput.dispatchEvent(new Event('input', { bubbles: true }));
    });
    // Fewer than 3 found: close spellings of the search among this tab's
    // facilities, as "Did you mean" buttons. Facilities already shown are left
    // out, so a picked name doesn't keep suggesting itself.
    if (shownFacilities < 3 && searchTerm.length >= 4) {
        const entries = [];
        directorySections.forEach(entry => (entry && entry.facilities || []).forEach(facility => {
            if (!facility.name || (shownNames && shownNames.has(facility.name))) return;
            entries.push({ key: facility.name, label: facility.name,
                tokens: facility.nameTokens || (facility.nameTokens = directorySearchTokens(facility.name)) });
        }));
        directoryCloseLine(note, directoryCloseMatches(searchTerm, entries, 5), document.getElementById('searchInput'));
    }
}

// Functions for your template features
function clearSearch() {
    const searchInput = document.getElementById('searchInput');
    const statusFilter = document.getElementById('statusFilter');
    const sortBy = document.getElementById('sortBy');
    const clearButton = document.getElementById('clearSearch');

    if (searchInput) searchInput.value = '';
    if (statusFilter) statusFilter.value = '';
    // The select has no ''-valued option; reset to its first (default) option.
    if (sortBy) sortBy.selectedIndex = 0;
    if (clearButton) clearButton.style.display = 'none';
    window.currentLetterFilter = '';
    filterFacilities();
}

// Expose to global scope for inline onclick handlers
window.clearSearch = clearSearch;

window.loadFacilityDocuments = async function(folderId, containerOrId) {
    const container = (containerOrId instanceof Element)
        ? containerOrId
        : document.getElementById(containerOrId);
    if (!container) return;

    const parsedId = parseInt(folderId, 10);
    if (!Number.isFinite(parsedId)) {
        console.warn('Facilities script: invalid folder id', folderId);
        return;
    }

    const restBase = getRestBase();

    // Keep the label, show loading in value
    const labelSpan = container.querySelector('.field-label') ? container.querySelector('.field-label').outerHTML : '';
    container.innerHTML = `${labelSpan}<span class="field-value">Loading Document Library...</span>`;

    try {
        // Use the shortcode renderer to get the full FileBird library display
        const response = await fetch(`${restBase}render-folder-shortcode?id=${parsedId}`);
        if (!response.ok) throw new Error('Failed to load library');
        const data = await response.json();

        if (!data.html || data.html.trim() === '') {
             // Fallback to simple list if shortcode returns nothing
             await loadFacilityDocumentsFallback(parsedId, container);
             return;
        }

        container.innerHTML = `<div class="filebird-library-container" style="grid-column: 1 / -1; margin-top: 10px;">${data.html}</div>`;

    } catch (e) {
        console.warn('Shortcode render failed, trying fallback list...', e);
        await loadFacilityDocumentsFallback(parsedId, container);
    }
};



const fetchLinkPreview = async url => {
    if (!url) return null;
    if (linkPreviewCache.has(url)) return linkPreviewCache.get(url);
    if (linkPreviewInflight.has(url)) return linkPreviewInflight.get(url);

    const restBase = getRestBase();
    const requestUrl = `${restBase}link-preview?url=${encodeURIComponent(url)}`;
    const promise = fetch(requestUrl, { credentials: 'same-origin' })
        .then(response => response.ok ? response.json() : null)
        .catch(() => null);

    linkPreviewInflight.set(url, promise);
    const data = await promise;
    linkPreviewInflight.delete(url);

    if (data && typeof data === 'object') {
        linkPreviewCache.set(url, data);
        return data;
    }

    return null;
};

const updateLinkPreviewCard = (card, preview, url) => {
    if (!card) return;
    const titleEl = card.querySelector('.field-note-link-title');
    const domainEl = card.querySelector('.field-note-link-domain');
    const thumbEl = card.querySelector('.field-note-link-thumb');

    const fallbackDomain = url.replace(/^https?:\/\//i, '').split('/')[0];
    const title = (preview && preview.title) ? preview.title : (fallbackDomain || url);
    const site = (preview && preview.site_name) ? preview.site_name : (fallbackDomain || '');

    if (titleEl) titleEl.textContent = title;
    if (domainEl) domainEl.textContent = site || fallbackDomain || '';

    if (thumbEl) {
        if (preview && preview.image) {
            const safeImage = escapeHtmlValue(preview.image);
            const safeAlt = escapeHtmlValue(title);
            thumbEl.innerHTML = `<img src="${safeImage}" alt="${safeAlt}">`;
        } else {
            const placeholderText = escapeHtmlValue(site || fallbackDomain || 'Link');
            thumbEl.innerHTML = `<span class="field-note-link-placeholder">${placeholderText}</span>`;
        }
    }
};


let docModalHandlersBound = false;

function ensureDocumentModal() {
    let modal = document.getElementById('kop-doc-modal');
    if (modal) return modal;

    modal = document.createElement('div');
    modal.id = 'kop-doc-modal';
    modal.className = 'kop-doc-modal';
    modal.setAttribute('aria-hidden', 'true');
    modal.innerHTML = `
        <div class="kop-doc-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="kop-doc-modal-title">
            <div class="kop-doc-modal__header">
                <h3 class="kop-doc-modal__title" id="kop-doc-modal-title">Document</h3>
                <button type="button" class="kop-doc-modal__close" aria-label="Close">&times;</button>
            </div>
            <div class="kop-doc-modal__body"></div>
            <div class="kop-doc-modal__footer">
                <a class="kop-doc-modal__btn kop-doc-modal__open" href="#" target="_blank" rel="noopener">Open in new tab</a>
                <a class="kop-doc-modal__btn kop-doc-modal__download" href="#" download>Download</a>
            </div>
        </div>
    `;

    document.body.appendChild(modal);

    const close = () => closeDocumentModal(modal);
    const closeBtn = modal.querySelector('.kop-doc-modal__close');
    if (closeBtn) closeBtn.addEventListener('click', close);
    modal.addEventListener('click', event => {
        if (event.target === modal) close();
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && modal.classList.contains('is-open')) {
            close();
        }
    });

    return modal;
}

function closeDocumentModal(modal) {
    const target = modal || document.getElementById('kop-doc-modal');
    if (!target) return;
    target.classList.remove('is-open');
    target.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('kop-doc-modal-open');
}

function getFileExtension(url) {
    if (!url || typeof url !== 'string') return '';
    const cleaned = url.split('#')[0].split('?')[0];
    const parts = cleaned.split('.');
    if (parts.length < 2) return '';
    return parts.pop().toLowerCase();
}

function openDocumentModalFromLink(link) {
    if (!link) return;

    const url = link.getAttribute('href') || '';
    if (!url) return;

    const title = (link.dataset && link.dataset.title)
        ? link.dataset.title
        : (link.querySelector('.doc-title') ? link.querySelector('.doc-title').textContent.trim() : 'Document');

    const mime = (link.dataset && link.dataset.mime) ? link.dataset.mime : '';
    const ext = getFileExtension(url);
    const thumb = (link.dataset && link.dataset.thumb)
        ? link.dataset.thumb
        : (link.querySelector('.doc-thumbnail img') ? link.querySelector('.doc-thumbnail img').getAttribute('src') : '');

    const isPdf = ext === 'pdf' || mime === 'application/pdf';
    const isImage = (mime && mime.indexOf('image/') === 0) || ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'].includes(ext);
    const isVideo = (mime && mime.indexOf('video/') === 0) || ['mp4', 'webm', 'mov', 'm4v', 'avi'].includes(ext);
    const isAudio = (mime && mime.indexOf('audio/') === 0) || ['mp3', 'wav', 'ogg', 'm4a'].includes(ext);

    const modal = ensureDocumentModal();
    const titleEl = modal.querySelector('.kop-doc-modal__title');
    const bodyEl = modal.querySelector('.kop-doc-modal__body');
    const openLink = modal.querySelector('.kop-doc-modal__open');
    const downloadLink = modal.querySelector('.kop-doc-modal__download');

    if (titleEl) titleEl.textContent = title || 'Document';
    if (openLink) openLink.href = url;
    if (downloadLink) downloadLink.href = url;

    if (bodyEl) {
        bodyEl.innerHTML = '';
        const viewer = document.createElement('div');
        viewer.className = 'kop-doc-modal__viewer';

        if (isPdf && navigator.pdfViewerEnabled === false) {
            viewer.classList.add('kop-doc-modal__viewer--nopdf');
            // Same as js/document-library.js: no in-page PDF viewer (most
            // phones), so the cover and a pointer to the buttons.
            if (thumb) {
                const img = document.createElement('img');
                img.src = thumb;
                img.alt = title || 'Document preview';
                viewer.appendChild(img);
            }
            const note = document.createElement('div');
            note.className = 'kop-doc-modal__placeholder';
            note.textContent = 'This browser cannot show the PDF here. Use "Open in new tab" or "Download" below.';
            viewer.appendChild(note);
        } else if (isPdf) {
            // Not lazy: built before the modal is shown (js/document-library.js).
            const iframe = document.createElement('iframe');
            iframe.src = url;
            iframe.setAttribute('title', title || 'PDF preview');
            viewer.appendChild(iframe);
        } else if (isImage) {
            const img = document.createElement('img');
            img.src = url;
            img.alt = title || 'Image preview';
            viewer.appendChild(img);
        } else if (isVideo) {
            const video = document.createElement('video');
            video.controls = true;
            video.src = url;
            viewer.appendChild(video);
        } else if (isAudio) {
            const audio = document.createElement('audio');
            audio.controls = true;
            audio.src = url;
            viewer.appendChild(audio);
        } else if (thumb) {
            const img = document.createElement('img');
            img.src = thumb;
            img.alt = title || 'Document preview';
            viewer.appendChild(img);
        } else {
            const placeholder = document.createElement('div');
            placeholder.className = 'kop-doc-modal__placeholder';
            placeholder.textContent = 'Preview not available.';
            viewer.appendChild(placeholder);
        }

        bodyEl.appendChild(viewer);
    }

    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('kop-doc-modal-open');
}

function attachDocumentModalHandlers() {
    if (docModalHandlersBound) return;
    docModalHandlersBound = true;

    document.addEventListener('click', event => {
        const link = event.target && event.target.closest ? event.target.closest('.tti-program-index-wrapper .doc-link') : null;
        if (!link) return;
        if (link.dataset && link.dataset.kopNoModal === 'true') return;
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.button === 1) return;

        event.preventDefault();
        openDocumentModalFromLink(link);
    });
}

function loadLinkPreviews(scope) {
    const root = scope && scope.querySelectorAll ? scope : document;
    const cards = root.querySelectorAll('.field-note-link-card[data-url]');
    cards.forEach(card => {
        if (card.dataset && card.dataset.previewLoaded === 'true') return;
        if (card.dataset) card.dataset.previewLoaded = 'true';
        const url = card.dataset ? card.dataset.url : '';
        if (!url) return;
        fetchLinkPreview(url).then(preview => {
            updateLinkPreviewCard(card, preview, url);
        });
    });
}

function hydrateFacilityDetails(details) {
    const template = details.querySelector(':scope > .facility-extra-template');
    const content = details.querySelector(':scope > .facility-extra-content');
    if (!template || !content) return;

    content.replaceChildren(template.content.cloneNode(true));
    template.remove();
    attachDocumentButtons(content);
    loadLinkPreviews(content);
}

function attachDocumentButtons(scope) {
    const root = scope && scope.querySelectorAll ? scope : document;
    const buttons = root.querySelectorAll('.doc-library-button');
    buttons.forEach(button => {
        if (button.dataset && button.dataset.kopBound === 'true') return;
        if (button.dataset) button.dataset.kopBound = 'true';
        button.addEventListener('click', event => {
            event.preventDefault();
            const folderId = button.dataset ? button.dataset.folderId : '';
            const container = button.closest('[data-documents-container="true"], .field-row');
            if (typeof window.loadFacilityDocuments === 'function') {
                window.loadFacilityDocuments(folderId, container);
            } else {
                console.warn('Facilities script: loadFacilityDocuments is not available');
            }
        });
    });
}

async function loadFacilityDocumentsFallback(folderId, container) {
    try {
        const restBase = getRestBase();
        const response = await fetch(`${restBase}folder-content?id=${folderId}`);
        if (!response.ok) throw new Error('Failed to load content');
        const files = await response.json();

        const labelSpan = container.querySelector('.field-label') ? container.querySelector('.field-label').outerHTML : '';

        if (Array.isArray(files) && files.length === 0) {
            container.innerHTML = `${labelSpan}<span class="field-value">No documents found.</span>`;
            return;
        }

        const safeFiles = Array.isArray(files) ? files : [];
        const fileItems = safeFiles.map(file => {
            if (!file || typeof file !== 'object') return '';

            const title = escapeHtmlValue(toTitleCase(file.title || 'Document'));
            const rawUrl = typeof file.url === 'string' ? file.url : '';
            const url = escapeHtmlValue(rawUrl || '');
            const mime = typeof file.mime_type === 'string' ? file.mime_type : '';
            const isImage = mime.includes('image');
            const extRaw = rawUrl.split('.').pop() ? rawUrl.split('.').pop().split('?')[0].split('#')[0] : '';
            const extText = escapeHtmlValue(extRaw ? extRaw.toUpperCase() : 'FILE');
            const extClass = extRaw ? extRaw.toLowerCase().replace(/[^a-z0-9]/g, '') : 'file';
            const date = file.date ? new Date(file.date).toLocaleDateString() : '';
            const dateHtml = date ? `<span class="doc-meta">${escapeHtmlValue(date)}</span>` : '';
            const thumbUrlRaw = file.thumb_url || file.thumbnail_url || (isImage ? rawUrl : '');
            const thumbUrl = escapeHtmlValue(thumbUrlRaw || '');
            const hasThumb = thumbUrl.length > 0;
            const thumbHtml = hasThumb
                ? `<img src="${thumbUrl}" alt="${title}">`
                : `<span class="doc-icon doc-icon-${extClass}">${extText}</span>`;

            return `
                <li class="doc-item" data-title="${title}">
                    <a href="${url}" class="doc-link" target="_blank" rel="noopener" data-title="${title}" data-mime="${escapeHtmlValue(mime)}" data-thumb="${thumbUrl}">
                        <div class="doc-thumbnail">${thumbHtml}</div>
                        <div class="doc-info">
                            <span class="doc-title">${title}</span>
                            ${dateHtml}
                        </div>
                    </a>
                </li>
            `;
        }).filter(Boolean).join('');

        const listHtml = `<ul class="doc-list doc-layout-grid">${fileItems}</ul>`;
        container.innerHTML = `${labelSpan}<span class="field-value">${listHtml}</span>`;
    } catch (e) {
        console.error(e);
        container.innerHTML = `<span class="field-value" style="color:#d45500">Error loading documents.</span>`;
    }
}

function setupAlphabetFilter() {
    const alphabetFilter = document.getElementById('alphabet-filter');
    if (!alphabetFilter) return;

    const letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split('');    
    alphabetFilter.innerHTML = letters.map(letter =>
        `<button onclick="filterByLetter('${letter}')">${letter}</button>`
    ).join('') + '<button onclick="filterByLetter(\'\')">All</button>';
}

function filterByLetter(letter) {
    // Track the letter separately instead of stuffing it into the search box
    // (which substring-matched it anywhere in the name/location).
    window.currentLetterFilter = letter || '';
    filterFacilities();
}

// Expose to global scope for inline onclick handlers
window.filterByLetter = filterByLetter;

// Bound once: it runs before and after the data loads, and a second
// anonymous keyup handler filtered every company twice per keystroke.
let controlListenersBound = false;
let searchDebounce = null;
function setupEventListeners() {
    attachDocumentModalHandlers();
    if (controlListenersBound) return;
    controlListenersBound = true;

    // Setup search input
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const clearBtn = document.getElementById('clearSearch');
            if (clearBtn) {
                clearBtn.style.display = this.value ? 'inline-block' : 'none';
            }
            clearTimeout(searchDebounce);
            searchDebounce = setTimeout(filterFacilities, 150);
        });
    }

    // Setup status filter
    const statusFilter = document.getElementById('statusFilter');
    if (statusFilter) {
        statusFilter.addEventListener('change', filterFacilities);
    }

    // Setup sort dropdown
    const sortBy = document.getElementById('sortBy');
    if (sortBy) {
        sortBy.addEventListener('change', handleSort);
    }
}

function handleSort() {
    const sortDropdown = document.getElementById('sortBy');
    const sortValue = sortDropdown ? sortDropdown.value : 'name';
    const operatorSections = Array.from(document.querySelectorAll('#facilities-container .operator-section'));
    const container = document.querySelector('#facilities-container .facilities-database');

    if (!container) return;

    // Local comparator: compareDisplayText is scoped inside displayFacilities
    // and is not reachable from this top-level function.
    const compareOperatorText = (a, b) => {
        const textA = (a || '').toString().trim();
        const textB = (b || '').toString().trim();
        if (!textA && !textB) return 0;
        if (!textA) return 1;
        if (!textB) return -1;
        return textA.localeCompare(textB, undefined, { numeric: true, sensitivity: 'base' });
    };

    const byName = (a, b) => compareOperatorText(a.dataset.operatorShown || a.dataset.operator, b.dataset.operatorShown || b.dataset.operator);
    const reportCount = (section) => Number(section.dataset.reportCount) || 0;

    switch (sortValue) {
        case 'reports-desc':
            // Most inspection reports on file (data-report-count stamped at render), then A-Z.
            operatorSections.sort((a, b) => (reportCount(b) - reportCount(a)) || byName(a, b));
            break;
        case 'violations-only':
        case 'name':
        default:
            operatorSections.sort(byName);
    }

    // Re-append sorted sections
    operatorSections.forEach(section => container.appendChild(section));

    // Visibility is owned by filterFacilities(), which reads the dropdown for
    // the violations-only mode. Re-running it resets every section's display
    // from the current search/status/letter state, so leaving violations-only
    // restores the sections and cards it hid.
    filterFacilities();
}

function toggleAllFacilityDetails(button) {
    const operatorSection = button.closest('.operator-section');
    const facilityDetails = operatorSection.querySelectorAll('.facility-expanded-info');
    const isExpanding = button.textContent.includes('Expand'); 

    facilityDetails.forEach(detail => {
        detail.open = isExpanding;
        if (isExpanding) hydrateFacilityDetails(detail);
    });

    button.textContent = isExpanding ? 'Collapse All Facility Details' : 'Expand All Facility Details';
}

// The directory page loads in steps, each only what the next screen needs:
//   kopDirectoryData()        the index feed: every company and place with
//                             each facility cut to what the lists show and
//                             search (kop/v1/facilities?view=index), once for
//                             both tabs.
//   kopDirectoryDetail(keys)  the full records of the companies or places a
//                             visitor opens (?view=detail&key[]=), and the
//                             FileBird folder list their document buttons
//                             match against, fetched with the first one.
// When the REST feed fails, api/get-master-data.php (the whole feed at once)
// stands in, and kopDirectoryDetail reads from it.
const withQuery = (url, params) => {
    try {
        const out = new URL(url, window.location.href);
        params.forEach(([k, v]) => out.searchParams.append(k, v));
        return out.toString();
    } catch (e) {
        const query = params.map(([k, v]) => encodeURIComponent(k) + '=' + encodeURIComponent(v)).join('&');
        return url + (url.indexOf('?') === -1 ? '?' : '&') + query;
    }
};

const fetchJson = async url => {
    const response = await fetch(url, { credentials: 'same-origin' });
    if (!response.ok) throw new Error('HTTP ' + response.status + ' ' + response.statusText);
    const text = await response.text();
    try {
        return JSON.parse(text);
    } catch (parseError) {
        throw new Error('Invalid JSON (' + parseError.message + ')');
    }
};

let directoryDataPromise = null;
let directoryFull = null;
window.kopDirectoryData = function() {
    if (directoryDataPromise) return directoryDataPromise;

    const facilitiesConfig = window.facilitiesConfig || {};
    const restUrl = typeof facilitiesConfig.jsonDataUrl === 'string' ? facilitiesConfig.jsonDataUrl.trim() : '';
    const configUrls = Array.isArray(facilitiesConfig.jsonFileUrls) ? facilitiesConfig.jsonFileUrls : [];
    // The REST index first, then the whole feed from the other sources
    // (inc/enqueue.php, the template). There is no static copy:
    // js/data/facilities_master.json never existed.
    const candidates = [];
    if (restUrl) candidates.push({ url: withQuery(restUrl, [['view', 'index']]), index: true });
    configUrls.forEach(url => {
        if (typeof url === 'string' && url.trim() && url.trim() !== restUrl) candidates.push({ url: url.trim(), index: false });
    });

    directoryDataPromise = (async () => {
        if (!candidates.length) throw new Error('no dataset URL is configured.');
        const failureSummaries = [];
        for (const candidate of candidates) {
            try {
                const data = await fetchJson(candidate.url);
                if (!data || !data.projects) throw new Error('No projects in response');
                // An older server ignores ?view=index and sends everything.
                if (data.view !== 'index') directoryFull = data;
                return data;
            } catch (candidateError) {
                console.warn('Facilities script: failed to load dataset from', candidate.url, candidateError);
                failureSummaries.push(candidate.url + ' → ' + candidateError.message);
            }
        }
        throw new Error('Tried ' + failureSummaries.length + ' URL(s): ' + failureSummaries.join('; '));
    })();
    directoryDataPromise.catch(() => { directoryDataPromise = null; });
    return directoryDataPromise;
};

let foldersPromise = null;
const loadFolders = () => {
    if (!foldersPromise) {
        foldersPromise = fetch(`${getRestBase()}folders`, { credentials: 'same-origin' })
            .then(response => response.ok ? response.json() : null)
            .then(folders => {
                if (folders) {
                    window.filebirdFolders = dropEmptyFolders(folders);
                    window.filebirdFolderMap = null;
                }
            })
            .catch(e => console.warn('Facilities script: failed to load FileBird folders', e));
    }
    return foldersPromise;
};

const detailCache = new Map();
// Resolves to { key: full project } for the keys asked for (keys the feed
// does not have are left out). Each key is fetched once.
window.kopDirectoryDetail = function(keys) {
    const wanted = Array.from(new Set((keys || []).filter(Boolean)));
    const collect = () => {
        const out = {};
        wanted.forEach(key => {
            const project = detailCache.get(key);
            if (project) out[key] = project;
        });
        return out;
    };

    return Promise.all([window.kopDirectoryData(), loadFolders()]).then(async () => {
        const missing = wanted.filter(key => !detailCache.has(key));
        if (!missing.length) return collect();
        if (directoryFull) {
            missing.forEach(key => detailCache.set(key, directoryFull.projects[key] || null));
            return collect();
        }
        const restUrl = (window.facilitiesConfig || {}).jsonDataUrl;
        const data = await fetchJson(withQuery(restUrl, [['view', 'detail']].concat(missing.map(key => ['key[]', key]))));
        const projects = (data && data.projects) || {};
        missing.forEach(key => detailCache.set(key, projects[key] || null));
        return collect();
    });
};

// The parent company tab renders the first time it is shown: on load when it
// is the open tab, otherwise on kop:company-tab-shown from the tab switcher.
let companyTabStarted = false;
function startCompanyTab() {
    if (companyTabStarted) return;
    const facilitiesContainer = document.getElementById('facilities-container');
    if (!facilitiesContainer) return;
    companyTabStarted = true;

    window.kopDirectoryData().then(data => {
        displayFacilities(data, 'facilities-container');

        // Re-setup event listeners after data is loaded to ensure they work
        setupEventListeners();

        // Deep link: ?search= (used by the site search results page)
        // pre-fills the filter once the facilities are rendered.
        const initialSearch = new URLSearchParams(window.location.search).get('search');
        const panel = document.getElementById('kop-dir-panel-company');
        const onLocationTab = new URLSearchParams(window.location.search).get('view') === 'location';
        if (initialSearch && !onLocationTab && (!panel || !panel.hidden)) {
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.value = initialSearch;
                const clearBtn = document.getElementById('clearSearch');
                if (clearBtn) clearBtn.style.display = 'inline-block';
                filterFacilities();
            }
        }
    }).catch(error => {
        companyTabStarted = false;
        console.error('Facilities script: unable to load facilities data. ' + error.message);
        facilitiesContainer.innerHTML = '<p>Error loading facilities data. ' + escapeHtmlValue(error.message) + '</p>';
    });
}

document.addEventListener('kop:company-tab-shown', startCompanyTab);
document.addEventListener('DOMContentLoaded', function() {
    const facilitiesContainer = document.getElementById('facilities-container');
    if (!facilitiesContainer) {
        console.info('Facilities script: no facilities-container element present, skipping data fetch.');
        return;
    }

    // Setup your template features when the container exists
    setupAlphabetFilter();
    setupEventListeners();

    // Start the download at once whichever tab is open.
    window.kopDirectoryData().catch(() => {});

    const panel = document.getElementById('kop-dir-panel-company');
    if (!panel || !panel.hidden) startCompanyTab();
});

})();
