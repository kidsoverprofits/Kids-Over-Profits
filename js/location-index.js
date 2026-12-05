
// Location Index Display
// Styled to match TTI Program Index (Grouped by State/Country)

(function() {

// js/shared/facility-resources.js, enqueued as a dependency. The no-op
// fallback keeps the index rendering if that script fails to load. Resolved
// lazily so load order within the footer cannot leave this stale.
const resourceUi = {
    renderChecklist: (facility, opts) => (window.KOP && window.KOP.resources)
        ? window.KOP.resources.renderChecklist(facility, opts)
        : ''
};

const getRestBase = () => {
    const configured = (window.locationIndexConfig && typeof window.locationIndexConfig.restUrl === 'string')
        ? window.locationIndexConfig.restUrl.trim()
        : '';
    if (configured) return configured.endsWith('/') ? configured : configured + '/';
    return '/wp-json/kop/v1/';
};

const escapeHtmlValue = value => {
    if (value === null || value === undefined) return '';
    const text = typeof value === 'string' ? value : String(value);
    if (!text) return '';
    return text.replace(/[&<>\"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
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

function attachDocumentButtons(scope) {
    const root = scope && scope.querySelectorAll ? scope : document;
    const buttons = root.querySelectorAll('.doc-library-button');
    buttons.forEach(button => {
        if (button.dataset && button.dataset.kopBound === 'true') return;
        if (button.dataset) button.dataset.kopBound = 'true';
        button.addEventListener('click', event => {
            event.preventDefault();
            const folderId = button.dataset ? button.dataset.folderId : '';
            const container = button.closest('.field-row');
            loadLocationDocuments(folderId, container);
        });
    });
}

async function loadFacilityDocumentsFallback(folderId, container) {
    try {
        const restBase = getRestBase();
        const response = await fetch(`${restBase}folder-content?id=${folderId}&merge=name`, { credentials: 'same-origin' });
        if (!response.ok) throw new Error('Failed to load content');
        const files = await response.json();

        const labelSpan = container.querySelector('.field-label') ? container.querySelector('.field-label').outerHTML : '<span class="field-label">Documents</span>';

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

// Kept to this tab: assigning window.loadFacilityDocuments replaced the
// parent company tab's loader on the shared directory page.
async function loadLocationDocuments(folderId, containerOrId) {
    const container = (containerOrId instanceof Element)
        ? containerOrId
        : document.getElementById(containerOrId);
    if (!container) return;

    const parsedId = parseInt(folderId, 10);
    if (!Number.isFinite(parsedId)) {
        console.warn('Location index: invalid folder id', folderId);
        return;
    }

    const restBase = getRestBase();
    const labelSpan = container.querySelector('.field-label') ? container.querySelector('.field-label').outerHTML : '<span class="field-label">Documents</span>';
    container.innerHTML = `${labelSpan}<span class="field-value">Loading Document Library...</span>`;

    try {
        const response = await fetch(`${restBase}render-folder-shortcode?id=${parsedId}&merge=name`, { credentials: 'same-origin' });
        if (!response.ok) throw new Error('Failed to load library');
        const data = await response.json();

        if (!data.html || data.html.trim() === '') {
            await loadFacilityDocumentsFallback(parsedId, container);
            return;
        }

        container.innerHTML = `<div class="filebird-library-container" style="grid-column: 1 / -1; margin-top: 10px;">${data.html}</div>`;
    } catch (e) {
        console.warn('Location index: shortcode render failed, trying fallback list...', e);
        await loadFacilityDocumentsFallback(parsedId, container);
    }
}

// The "By location" tab of the facility directory (page-tti-program-index.php).
// Its controls carry a loc- prefix so they do not collide with the parent
// company tab's. The data loads the first time the tab is shown
// (kop:location-tab-shown from the tab switcher), not on page load.
function initLocationIndex() {
    const containerId = 'locations-container';
    if (!document.getElementById(containerId)) return;
    const searchInput = document.getElementById('loc-searchInput');
    const typeFilter = document.getElementById('loc-typeFilter');
    // ?view=location&type=country (or state) opens the tab pre-filtered;
    // the retired /international/ and /location-index/ pages redirect here.
    const initialParams = new URLSearchParams(window.location.search);
    const initialType = initialParams.get('type');
    if (typeFilter && (initialType === 'country' || initialType === 'state')) {
        typeFilter.value = initialType;
    }
    // /location-index/?search=<name> opens filtered to that facility; thin
    // /facility/<slug>/ records and the network map land here.
    const initialSearch = (initialParams.get('search') || '').trim();
    if (searchInput && initialSearch) {
        searchInput.value = initialSearch;
    }
    const sortBy = document.getElementById('loc-sortBy');
    const clearSearchBtn = document.getElementById('loc-clearSearch');
    const alphabetFilter = document.getElementById('loc-alphabet-filter');

    let allLocations = [];
    let filteredLocations = [];

    const US_STATES = new Set([
        'ALABAMA', 'ALASKA', 'ARIZONA', 'ARKANSAS', 'CALIFORNIA', 'COLORADO', 'CONNECTICUT',
        'DELAWARE', 'FLORIDA', 'GEORGIA', 'HAWAII', 'IDAHO', 'ILLINOIS', 'INDIANA', 'IOWA',
        'KANSAS', 'KENTUCKY', 'LOUISIANA', 'MAINE', 'MARYLAND', 'MASSACHUSETTS', 'MICHIGAN',
        'MINNESOTA', 'MISSISSIPPI', 'MISSOURI', 'MONTANA', 'NEBRASKA', 'NEVADA', 'NEW HAMPSHIRE',
        'NEW JERSEY', 'NEW MEXICO', 'NEW YORK', 'NORTH CAROLINA', 'NORTH DAKOTA', 'OHIO',
        'OKLAHOMA', 'OREGON', 'PENNSYLVANIA', 'RHODE ISLAND', 'SOUTH CAROLINA', 'SOUTH DAKOTA',
        'TENNESSEE', 'TEXAS', 'UTAH', 'VERMONT', 'VIRGINIA', 'WASHINGTON', 'WEST VIRGINIA',
        'WISCONSIN', 'WYOMING'
    ]);
    // Places that are part of the United States without being states: listed with the states (Claude note #3).
    const US_OTHER = new Set([
        'DISTRICT OF COLUMBIA', 'WASHINGTON DC', 'WASHINGTON D.C.', 'PUERTO RICO', 'VIRGIN ISLANDS',
        'US VIRGIN ISLANDS', 'U.S. VIRGIN ISLANDS', 'GUAM', 'AMERICAN SAMOA', 'NORTHERN MARIANA ISLANDS'
    ]);
    const isUsPlace = name => {
        const key = cleanText(name).toUpperCase();
        return US_STATES.has(key) || US_OTHER.has(key);
    };

    const normalizeFolderMatchText = value => cleanText(value).toLowerCase().replace(/[^\w\s]/g, '').trim();

    const findMatchingFilebirdFolder = facilityName => {
        if (!window.filebirdFolders || !Array.isArray(window.filebirdFolders)) return null;
        const rawFacilityName = cleanText(facilityName).toLowerCase().trim();
        if (!rawFacilityName || !normalizeFolderMatchText(rawFacilityName)) return null;
        try {
            return matchFolderByName(window.filebirdFolders, rawFacilityName, isPlaceFolderName);
        } catch (error) {
            console.warn('[KOP] Folder matching error for facility "' + rawFacilityName + '":', error);
            return null;
        }
    };

    // --- Shared utility helpers for rendering ---

    const toArray = value => Array.isArray(value) ? value : [];

    const cleanText = value => {
        if (typeof value === 'string') return value.trim();
        if (typeof value === 'number') return String(value);
        return '';
    };

    const isValueEmpty = (value) => {
        if (value === null || value === undefined) return true;
        if (typeof value === 'boolean') return !value; 
        if (typeof value === 'string') {
            const lower = value.trim().toLowerCase();
            if (!lower) return true; // empty or whitespace-only
            // Migration bookkeeping lines (inc/facility-store.php) are for the admin form, not readers.
            if (lower.startsWith('migration:')) return true;
            const placeholders = ['none', 'no', 'n/a', 'na', 'n.a.', 'n.a', 'unknown', 'null', 'undefined', 'false', 'empty', '-', '--', '—', '–', 'tbd', 'tba', '[]', '{}', 'not specified', 'not available', 'not applicable', 'no data', 'no info', 'no information', 'pending', 'none reported', 'not reported', 'no report', 'nil', 'unspecified'];
            if (placeholders.includes(lower)) return true;
            const stripped = lower.replace(/[.,;:\-–—]+$/, '');
            if (placeholders.includes(stripped)) return true;
            return false;
        }
        if (typeof value === 'number') return false; 
        if (Array.isArray(value)) return value.length === 0 || value.every(item => isValueEmpty(item));
        if (typeof value === 'object') {
            const keys = Object.keys(value);
            if (keys.length === 0) return true;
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

    // Drop folders that hold no live documents anywhere in their subtree, so
    // a name match never produces a button that opens onto an empty library.
    // The kop/v1/folders endpoint attaches the `files` count; a list without
    // it (older responses) is left alone.
    const dropEmptyFolders = folders => Array.isArray(folders)
        ? folders.filter(folder => !(folder && typeof folder.files === 'number' && folder.files <= 0))
        : folders;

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

    const htmlEscapeMap = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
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

    const joinList = values => toArray(values).filter(item => !isValueEmpty(item)).map(item => cleanText(item)).filter(item => item);

    const formatFieldLabel = (key) => {
        if (!key || typeof key !== 'string') return 'Field';
        let cleanKey = key.replace(/^(operator|facility|identification|facilityDetails|operatingPeriod|staff|accreditations|locationDetails|location_details)\./i, '').replace(/\./g, ' ');
        return cleanKey.replace(/([A-Z])/g, ' $1').replace(/has\s*/gi, '').replace(/\s+/g, ' ').trim().split(' ').map(word => word.charAt(0).toUpperCase() + word.slice(1).toLowerCase()).join(' ') || 'Field';
    };

    const getNotesForKey = (fieldNotes, key) => {
        if (!fieldNotes || typeof fieldNotes !== 'object' || !key) return [];
        const notes = fieldNotes[key];
        if (!notes) return [];
        const collected = [];
        const addNote = (text) => { if (text && text.trim()) collected.push(text.trim()); };
        if (Array.isArray(notes)) { notes.forEach(note => { if (typeof note === 'string') addNote(note); else if (note && typeof note === 'object' && note.text) addNote(note.text); }); } 
        else if (typeof notes === 'string') addNote(notes); 
        else if (notes && typeof notes === 'object' && notes.text) addNote(notes.text);
        return collected;
    };

    const getValueFromKeys = (obj, keys) => {
        if (!obj || typeof obj !== 'object') return null;
        for (const key of keys) {
            if (key.includes('.')) {
                const parts = key.split('.');
                let val = obj;
                for (const part of parts) { val = val && val[part]; if (val === undefined || val === null) break; }
                if (!isValueEmpty(val)) return typeof val === 'string' ? cleanText(val) : val;
            } else {
                if (!isValueEmpty(obj[key])) return typeof obj[key] === 'string' ? cleanText(obj[key]) : obj[key];
            }
        }
        return null;
    };

    const getFacilityDisplayName = facility => getValueFromKeys(facility, [
        'identification.name', 'identification.currentName',
        'name', 'programName', 'facilityName', 'title'
    ]) || '';

    // The name people know it by (identification.popularName, inc/facility-store.php) heads the card when one is
    // picked; the record's own name then shows as "Now known as" (after a past name) or "Also known as".
    const getFacilityPopularName = facility => cleanText(getValueFromKeys(facility, ['identification.popularName', 'popularName']) || '');
    const getFacilityShownName = facility => getFacilityPopularName(facility) || getFacilityDisplayName(facility);

    const mergeToolkit = window.KOPFacilityMerge;
    if (!mergeToolkit || typeof mergeToolkit.createApi !== 'function') {
        console.error('KOPFacilityMerge helper is missing. Include js/facility-merge.js before js/location-index.js.');
        document.getElementById(containerId).innerHTML = '<p>Error loading facility merge helpers.</p>';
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
    const buildCategoryFacilityMapById = (projects, predicate) =>
        mergeApi.buildCategoryFacilityMapById(projects, predicate);
    const mergeAndDedupeFacilities = (rawFacilities, facilitiesById) =>
        mergeApi.mergeAndDedupeFacilities(rawFacilities, facilitiesById);

    const sortFacilitiesAlphabetically = facilities => toArray(facilities)
        .slice()
        .sort((a, b) => compareDisplayText(getFacilityShownName(a), getFacilityShownName(b)));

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

    const renderInlineFieldNotes = (key, fieldNotes, usedKeys) => {
        let notes = getNotesForKey(fieldNotes, key);
        let matchedKey = key;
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

    // --- Fetch Data ---
    const extractProjects = data => {
        if (!data || typeof data !== 'object') return null;
        // REST kop/v1/facilities returns { source, projects }; get-master-data.php
        // returns { success, projects }. Accept either as long as projects exist.
        const projects = data.projects || (data.data && data.data.projects);
        if (!projects) return null;
        const count = Array.isArray(projects) ? projects.length : Object.keys(projects).length;
        return count > 0 ? projects : null;
    };

    async function fetchData() {
        // On the directory page the parent company tab owns the one download
        // of the feed and the folders (window.kopDirectoryData); reuse it.
        if (typeof window.kopDirectoryData === 'function') {
            let shared = null;
            try {
                shared = extractProjects(await window.kopDirectoryData());
            } catch (err) {
                console.warn('Location index: shared data load failed', err);
            }
            if (shared) {
                processData(shared);
                return;
            }
        }

        const config = window.locationConfig || {};
        const urls = (Array.isArray(config.jsonFileUrls) && config.jsonFileUrls.length)
            ? config.jsonFileUrls
            : ['/api/get-master-data.php'];

        let projects = null;
        for (const url of urls) {
            try {
                const response = await fetch(url, { credentials: 'same-origin' });
                if (!response.ok) continue;
                projects = extractProjects(await response.json());
                if (projects) break;
            } catch (err) {
                console.warn('Location index: data source failed', url, err);
            }
        }

        if (!projects) {
            document.getElementById(containerId).innerHTML = '<p>Error loading data.</p>';
            return;
        }

        try {
            const restBase = getRestBase();
            const foldersResponse = await fetch(`${restBase}folders`, { credentials: 'same-origin' });
            if (foldersResponse.ok) {
                window.filebirdFolders = dropEmptyFolders(await foldersResponse.json());
                window.filebirdFolderMap = null;
            }
        } catch (error) {
            console.warn('Location index: failed to load FileBird folders', error);
        }

        processData(projects);
    }

    let operatorFacilitiesById = new Map();

    function processData(projects) {
        // Merge duplicate location projects (e.g. a "Utah" row in locations_master
        // plus a "Utah" aggregate derived from facilities_master) into a single
        // entry keyed by normalized name, then enrich/dedupe facilities via shared
        // facility_id merge logic from KOPFacilityMerge.
        const locationMap = new Map();
        const projectList = Object.values(projects).filter(project => project && typeof project === 'object');
        operatorFacilitiesById = buildCategoryFacilityMapById(projectList, isOperatorCategory);

        Object.entries(projects).forEach(([projectKey, project]) => {
            if (!project || typeof project !== 'object' || !project.name) return;
            let isLocation = isLocationCategory(project);
            if (!isLocation && US_STATES.has(project.name.toUpperCase())) isLocation = true;
            if (!isLocation) return;

            const pData = getProjectData(project);
            const facilities = toArray(pData.facilities);
            if (facilities.length === 0) return;

            const mergeKey = normalizeTextKey(project.name);
            if (!mergeKey) return;

            if (locationMap.has(mergeKey)) {
                const existing = locationMap.get(mergeKey);
                existing.facilities = existing.facilities.concat(facilities);
                existing.projectKeys.push(projectKey);
            } else {
                locationMap.set(mergeKey, {
                    name: project.name,
                    type: isUsPlace(project.name) ? 'state' : 'country',
                    facilities: facilities.slice(),
                    projectKeys: [projectKey]
                });
            }
        });

        allLocations = Array.from(locationMap.values()).map(loc => ({
            name: loc.name,
            type: loc.type,
            projectKeys: loc.projectKeys,
            facilities: sortFacilitiesAlphabetically(
                mergeAndDedupeFacilities(loc.facilities, operatorFacilitiesById)
            )
        }));

        allLocations.sort((a, b) => compareDisplayText(a.name, b.name));
        renderAlphabetFilter();
        filterAndRender();
    }

    // Same buttons as the parent company tab's #alphabet-filter (both ids share
    // its CSS), with a delegated click instead of a global onclick.
    function renderAlphabetFilter() {
        if (!alphabetFilter) return;
        const letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split('');
        alphabetFilter.innerHTML = letters.map(letter =>
            `<button type="button" data-letter="${letter}">${letter}</button>`
        ).join('') + '<button type="button" data-letter="">All</button>';
        alphabetFilter.addEventListener('click', event => {
            const button = event.target.closest('button[data-letter]');
            if (!button) return;
            alphabetFilter.querySelectorAll('button').forEach(btn => btn.classList.toggle('active', btn === button));
            currentAlphaFilter = button.dataset.letter;
            filterAndRender();
        });
    }

    let currentAlphaFilter = '';

    // Word by word, the same rules as the company tab and kop_v2_search_words()
    // (inc/facility-v2-readers.php): two or more words match a facility whose
    // names, place, state or country hold every word, in any order, each at
    // the start of a word ("ohio wilderness camp", "boys camp summerfield").
    function searchTokens(text) {
        return String(text || '').toLowerCase()
            .replace(/['\u2018\u2019.]/g, '')
            .replace(/\s*&\s*/g, ' and ')
            .split(/[^\p{L}\p{N}]+/u)
            .filter(Boolean);
    }
    function searchWordsOf(query) {
        return Array.from(new Set(searchTokens(query).filter(w => w.length >= 2 && w !== 'the')));
    }
    function hasEveryWord(words, texts) {
        if (words.length < 2) return false;
        const hay = ' ' + searchTokens(texts.join(' ')).join(' ') + ' ';
        return words.every(w => hay.includes(' ' + w));
    }

    function filterAndRender() {
        const query = searchInput.value.trim().toLowerCase();
        const words = searchWordsOf(query);
        const typeQuery = typeFilter.value;

        filteredLocations = allLocations.map(loc => {
            const matchesType = !typeQuery || loc.type === typeQuery;
            const matchesAlpha = !currentAlphaFilter || loc.name.toUpperCase().startsWith(currentAlphaFilter);
            if (!matchesType || !matchesAlpha) return null;

            const matchesLocationName = loc.name.toLowerCase().includes(query);
            if (!query || matchesLocationName) return loc;

            // Search within facility names, former names, and aliases
            const matchingFacilities = loc.facilities.filter(facility => {
                const name = getFacilityDisplayName(facility).toLowerCase();
                if (name.includes(query) || getFacilityPopularName(facility).toLowerCase().includes(query)) return true;
                const formerNames = collectUniqueTexts(
                    getValueFromKeys(facility, ['identification.pastNames', 'pastNames', 'identification.formerNames', 'formerNames'])
                );
                const otherNames = collectUniqueTexts(
                    getValueFromKeys(facility, ['identification.otherNames', 'otherNames'])
                );
                if (formerNames.concat(otherNames).some(n => n.toLowerCase().includes(query))) return true;
                const place = getMergedLocation(facility);
                return hasEveryWord(words, [loc.name, name, getFacilityPopularName(facility), typeof place === 'string' ? place : '']
                    .concat(formerNames, otherNames));
            });

            if (matchingFacilities.length > 0) {
                return { ...loc, base: loc, facilities: matchingFacilities };
            }
            return null;
        }).filter(l => l !== null);

        updateCloseNote(query, words);

        const sortVal = sortBy.value;
        filteredLocations.sort((a, b) => {
            if (sortVal === 'name') return compareDisplayText(a.name, b.name);
            if (sortVal === 'count') return b.facilities.length - a.facilities.length;
            return 0;
        });

        renderList();
    }

    // Fewer than 3 facilities found: close spellings of the search (fuzzy
    // search, kopDirectoryCloseMatches() in js/tti-program-index.js, the
    // rules of kop_v2_search_close_hits()) as "Did you mean" buttons under
    // the controls. A place name that matches counts as found. Facilities
    // already shown are left out, so a picked name doesn't suggest itself.
    function updateCloseNote(query, words) {
        let note = document.getElementById('kop-loc-close-note');
        const found = filteredLocations.reduce((n, loc) => n + (loc.base ? loc.facilities.length : 3), 0);
        if (!query || query.length < 4 || found >= 3 || typeof window.kopDirectoryCloseMatches !== 'function') {
            if (note) note.hidden = true;
            return;
        }
        const shown = new Set();
        filteredLocations.forEach(loc => { if (loc.base) loc.facilities.forEach(f => shown.add(f)); });
        const entries = [];
        allLocations.forEach(loc => {
            const placeTokens = loc.placeTokens || (loc.placeTokens = searchTokens(loc.name));
            loc.facilities.forEach(facility => {
                if (shown.has(facility)) return;
                if (!facility.closeNames) {
                    const display = getFacilityDisplayName(facility);
                    const names = [display, getFacilityPopularName(facility)].concat(
                        collectUniqueTexts(getValueFromKeys(facility, ['identification.pastNames', 'pastNames', 'identification.formerNames', 'formerNames'])),
                        collectUniqueTexts(getValueFromKeys(facility, ['identification.otherNames', 'otherNames'])));
                    facility.closeNames = Array.from(new Set(names.filter(Boolean))).map(n => ({ name: n, tokens: searchTokens(n) }));
                }
                facility.closeNames.forEach(n => entries.push({ key: n.name.toLowerCase(), label: n.name, tokens: n.tokens, extra: placeTokens }));
            });
        });
        const names = window.kopDirectoryCloseMatches(query, entries, 5);
        if (!names.length) {
            if (note) note.hidden = true;
            return;
        }
        if (!note) {
            note = document.createElement('p');
            note.id = 'kop-loc-close-note';
            note.className = 'kop-dir-company-note';
            note.setAttribute('role', 'status');
            const controls = searchInput.closest('.controls');
            if (controls) controls.insertAdjacentElement('afterend', note);
            else return;
        }
        note.hidden = false;
        note.textContent = '';
        window.kopDirectoryCloseLine(note, names, searchInput);
    }

    function renderList() {
        const container = document.getElementById(containerId);
        container.innerHTML = '';

        if (filteredLocations.length === 0) {
            container.innerHTML = '<div class="no-results" style="grid-column: 1/-1; text-align: center; padding: 20px;">No locations found.</div>';
            return;
        }

        // United States first, then International, each under its own heading (Claude note #3).
        const groups = [
            { type: 'state', title: 'United States', grid: null },
            { type: 'country', title: 'International', grid: null }
        ];
        groups.forEach(group => {
            const places = filteredLocations.filter(loc => loc.type === group.type);
            if (!places.length) return;
            const heading = document.createElement('h2');
            heading.className = 'kop-loc-group-heading';
            heading.textContent = group.title + ' (' + places.length + ')';
            container.appendChild(heading);
            group.grid = document.createElement('div');
            group.grid.className = 'facilities-database';
            container.appendChild(group.grid);
        });
        const gridFor = loc => (groups.find(group => group.type === loc.type) || groups[1]).grid || groups[0].grid;

        filteredLocations.forEach(loc => {
            const grid = gridFor(loc);
            const details = document.createElement('details');
            details.className = 'operator-section';
            // A search that narrows to a few places shows its facilities without a second click.
            if (searchInput.value.trim() && filteredLocations.length <= 3) details.open = true;

            // -- Location Header --
            let headerHtml = `
                <summary class="operator-header">
                    <span class="operator-name" title="${loc.name}">${loc.name}</span>
                    <span class="operator-location">${loc.facilities.length} Facilities</span>
                </summary>
            `;

            details.innerHTML = headerHtml;
            grid.appendChild(details);

            // The facility cards are drawn the first time a place is opened.
            // Drawing all of them up front built ~16 MB of HTML (150,000
            // elements) and crashed the tab with "out of memory".
            const fill = () => {
                if (details.dataset.filled === 'true') return;
                details.dataset.filled = 'true';
                const old = details.querySelector(':scope > .operator-body-status');
                if (old) old.remove();
                const status = document.createElement('p');
                status.className = 'operator-body-status';
                status.setAttribute('role', 'status');
                status.textContent = 'Loading facilities...';
                details.appendChild(status);
                fullFacilitiesFor(loc).then(facilities => {
                    status.remove();
                    details.insertAdjacentHTML('beforeend', renderLocationContent({ ...loc, facilities }));
                    attachDocumentButtons(details);
                }).catch(error => {
                    console.error('Location index: could not load', loc.name, error);
                    details.dataset.filled = '';
                    status.textContent = 'Could not load these facilities. Close and reopen to try again.';
                });
            };
            if (details.open) fill();
            else details.addEventListener('toggle', () => { if (details.open) fill(); });
        });
    }

    // The list is drawn from the index feed (each facility cut to its names,
    // place and status); a place's full records are fetched the first time it
    // is opened (window.kopDirectoryDetail in js/tti-program-index.js). A
    // search-narrowed place shows the same facilities from the full records.
    const facilityKey = facility => mergeApi.getFacilityId(facility)
        || ('name:' + normalizeTextKey(getFacilityDisplayName(facility)));
    function fullFacilitiesFor(loc) {
        const base = loc.base || loc;
        if (typeof window.kopDirectoryDetail !== 'function' || !Array.isArray(base.projectKeys)) {
            return Promise.resolve(loc.facilities);
        }
        if (!base.fullFacilities) {
            base.fullFacilities = window.kopDirectoryDetail(base.projectKeys).then(found => {
                const facilities = [];
                base.projectKeys.forEach(key => {
                    if (found[key]) facilities.push(...toArray(getProjectData(found[key]).facilities));
                });
                // The list merges each facility with its copy under a company,
                // which is the same record; merging the full one with itself
                // folds the lists some records hold twice the same way.
                const linked = facilities.filter(f => operatorFacilitiesById.has(mergeApi.getFacilityId(f)));
                const selfMap = buildCategoryFacilityMapById([{ data: { facilities: linked } }], () => true);
                return facilities.length
                    ? sortFacilitiesAlphabetically(mergeAndDedupeFacilities(facilities, selfMap))
                    : base.facilities;
            });
            base.fullFacilities.catch(() => { base.fullFacilities = null; });
        }
        return base.fullFacilities.then(full => {
            if (loc === base) return full;
            const shown = new Set(loc.facilities.map(facilityKey));
            return full.filter(facility => shown.has(facilityKey(facility)));
        });
    }

    function renderLocationContent(loc) {
            let contentHtml = `<div class="operator-content-scrollable">`;

            loc.facilities.forEach(facility => {
                // Facility card rendering mirrors js/tti-program-index.js so both
                // directories present the same structured layout.
                const operatingPeriod = facility && facility.operatingPeriod ? facility.operatingPeriod : {};
                const fieldNotes = (facility && facility.fieldNotes) || {};
                const usedFieldNoteKeys = new Set();

                const statusLabelRaw = cleanText(operatingPeriod.status) || 'Unknown';
                const statusClass = statusLabelRaw.toLowerCase().replace(/[^a-z0-9]+/g, '-');
                const statusLabel = escapeHtml(statusLabelRaw);
                // Only show the status badge when a real status exists; an absent or
                // "unknown"/placeholder status renders no badge at all.
                const hasStatus = !isValueEmpty(operatingPeriod.status);

                const facilityHeaderRaw = getFacilityShownName(facility);
                const facilityRecordName = getFacilityDisplayName(facility);
                const facilityHeaderKey = normalizeTextKey(facilityHeaderRaw);
                const facilityHeader = escapeHtml(facilityHeaderRaw || 'Unnamed Facility');
                const facilityDatasetName = escapeAttribute(facilityHeaderRaw || 'Unnamed Facility');

                const facilityLocation = getMergedLocation(facility) ? escapeHtml(getMergedLocation(facility)) : '';

                let yearRange = '';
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

                // Subtext for former names, aliases, and current operator
                const formerNames = collectUniqueTexts(
                    getValueFromKeys(facility, ['identification.pastNames', 'pastNames', 'identification.formerNames', 'formerNames'])
                );
                const cleanHeaderText = value => cleanText(value).replace(/\s*\($/, '').trim();
                const allFormerNames = collectUniqueTexts(formerNames.map(cleanHeaderText));
                const formerNameKeys = new Set(allFormerNames.map(normalizeTextKey));
                const popularIsPast = facilityHeaderRaw !== facilityRecordName && formerNameKeys.has(facilityHeaderKey);
                const normalizedFormerNames = allFormerNames.filter(name => normalizeTextKey(name) !== facilityHeaderKey);
                const otherNames = collectUniqueTexts(
                    facilityHeaderRaw !== facilityRecordName && !popularIsPast ? [facilityRecordName] : [],
                    getValueFromKeys(facility, ['identification.otherNames', 'otherNames'])
                ).map(cleanHeaderText).filter(name => !formerNameKeys.has(normalizeTextKey(name)) && normalizeTextKey(name) !== facilityHeaderKey);
                const currentOp = getValueFromKeys(facility, ['identification.currentOperator', 'currentOperator', 'current_operator', 'sourceOperator.name']);
                // Current owner(s) for privately-owned facilities — suppressed from
                // "More details", so surface here or they'd be hidden entirely.
                const currentOwners = collectUniqueTexts(
                    getValueFromKeys(facility, ['identification.currentOwners', 'currentOwners', 'current_owners', 'identification.currentOwner', 'currentOwner', 'current_owner'])
                );
                const previousOwners = collectUniqueTexts(
                    getValueFromKeys(facility, ['identification.previousOwners', 'previousOwners', 'previous_owners', 'identification.previousOwner', 'previousOwner', 'previous_owner', 'identification.formerOwners', 'formerOwners', 'former_owners', 'identification.formerOwner', 'formerOwner', 'former_owner'])
                );

                // Some records place historical ownership phrases inside
                // current-owner fields. Reclassify those values to avoid
                // misleading "Owned by" copy.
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
                    if (/\b(previously|former(?:ly)?|prior)\b/i.test(ownerText)) {
                        previousOwnerList.push(ownerText.replace(/^\s*(previously|formerly|former|prior)\b[\s:;,-]*/i, '').trim() || ownerText);
                    } else {
                        currentOwnerList.push(ownerText);
                    }
                });
                // An explicit FileBird folder ID (set via the wiki program picker)
                // wins over fuzzy name matching — merged/renamed facilities often
                // have folders named for a former name that fuzzy matching misses.
                // But folder merges delete IDs: when the folder list is loaded and
                // the stored ID isn't in it, fall back to name matching. Only trust
                // a bare {id} while the folder list hasn't loaded yet.
                const explicitFolderId = parseInt(facility && facility.documentFolderId, 10);
                let matchingFolder;
                if (Number.isFinite(explicitFolderId) && explicitFolderId > 0) {
                    if (Array.isArray(window.filebirdFolders)) {
                        matchingFolder = window.filebirdFolders.find(folder => Number(folder.id) === explicitFolderId)
                            || findMatchingFilebirdFolder(facilityHeaderRaw);
                    } else {
                        matchingFolder = { id: explicitFolderId };
                    }
                } else {
                    matchingFolder = findMatchingFilebirdFolder(facilityHeaderRaw);
                }

                let subtextParts = [];
                if (popularIsPast) subtextParts.push(`Now known as: ${escapeHtml(facilityRecordName)}`);
                if (normalizedFormerNames.length > 0) subtextParts.push(`Formerly: ${escapeHtml(normalizedFormerNames.join(', '))}`);
                const aliasNames = collectUniqueTexts(otherNames, legalNameAliases);
                if (aliasNames.length > 0) subtextParts.push(`Also known as: ${escapeHtml(aliasNames.join(', '))}`);
                const uniqueCurrentOwners = collectUniqueTexts(currentOwnerList);
                const uniquePreviousOwners = collectUniqueTexts(previousOwnerList);
                if (uniqueCurrentOwners.length > 0) subtextParts.push(`Owned by: ${escapeHtml(uniqueCurrentOwners.join(', '))}`);
                if (uniquePreviousOwners.length > 0) subtextParts.push(`Previously owned by: ${escapeHtml(uniquePreviousOwners.join(', '))}`);
                if (currentOp && !isValueEmpty(currentOp)) {
                    if (statusClass === 'transferred' || statusClass === 'acquired') {
                        subtextParts.push(`<strong>Operator at transfer: ${escapeHtml(currentOp)}</strong>`);
                    } else {
                        subtextParts.push(`Operated by: ${escapeHtml(currentOp)}`);
                    }
                }
                let otherNamesHtml = subtextParts.length > 0 ? `<div class="facility-header-subtext">${subtextParts.join('<br>')}</div>` : '';

                // "At a glance" facts (Type / Ages / Gender / Capacity)
                const facilityFieldKeys = {
                    type: ['facilityDetails.type', 'type', 'programType', 'program_type', 'facilityType', 'facility_type', 'category', 'identification.type'],
                    capacity: ['facilityDetails.capacity', 'capacity', 'licensedCapacity', 'licensed_capacity', 'maxCapacity', 'max_capacity'],
                    gender: ['facilityDetails.gender', 'gender', 'servedGender', 'served_gender', 'sex'],
                    ageRangeText: ['facilityDetails.ageRange.label', 'facilityDetails.ageRange.display', 'facilityDetails.ageRange.text', 'ageRange.label', 'ageRange.display', 'ageRange.text', 'facilityDetails.ageRange', 'ageRange', 'age_range'],
                    ageMin: ['facilityDetails.ageRange.min', 'facilityDetails.ageRange.minimum', 'facilityDetails.ageRange.minAge', 'facilityDetails.ageRange.min_age', 'ageRange.min', 'ageRange.minimum', 'ageRange.minAge', 'ageRange.min_age', 'ageMin', 'age_min'],
                    ageMax: ['facilityDetails.ageRange.max', 'facilityDetails.ageRange.maximum', 'facilityDetails.ageRange.maxAge', 'facilityDetails.ageRange.max_age', 'ageRange.max', 'ageRange.maximum', 'ageRange.maxAge', 'ageRange.max_age', 'ageMax', 'age_max'],
                    notes: ['notes', 'note', 'summary', 'description', 'facilityDetails.notes', 'facilityDetails.note', 'facilityDetails.summary', 'facilityDetails.description', 'identification.notes']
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
                if (!isValueEmpty(typeValue)) factItems.push({ label: 'Type', value: escapeHtml(typeValue), note: typeFactNotes.join('; ') });
                if (ageDisplay) factItems.push({ label: 'Ages', value: escapeHtml(ageDisplay), note: ageFactNotes.join('; ') });
                if (!isValueEmpty(genderValue)) factItems.push({ label: 'Gender', value: escapeHtml(toTitleCase(genderValue)), note: genderFactNotes.join('; ') });
                if (!isValueEmpty(capacityValue)) factItems.push({ label: 'Capacity', value: escapeHtml(String(capacityValue)), note: capacityFactNotes.join('; ') });

                // Licensing record and report count from inspection_facilities /
                // inspection_reports (attached as inspection_stats by the server,
                // see kop_attach_inspection_stats_to_projects in inc/database.php).
                // Mirrors tti-program-index.js.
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

                // News section: the REST endpoint attaches linked_news[] to each nested
                // facility whose name matches a facilities_master row (see
                // kop_attach_linked_news_to_projects in inc/database.php). Mirrors the
                // News block in js/tti-program-index.js.
                const linkedNews = Array.isArray(facility.linked_news) ? facility.linked_news : [];
                let newsSectionHtml = '';
                if (linkedNews.length > 0) {
                    const formatNewsDate = value => {
                        if (!value) return '';
                        const ts = Date.parse(value);
                        if (isNaN(ts)) return value;
                        return new Date(ts).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
                    };
                    const newsItemsHtml = linkedNews.map(n => {
                        const title = escapeHtml(n.display_title || n.article_title || '(untitled)');
                        const titleHtml = n.article_url
                            ? `<a href="${escapeAttribute(newsHref(n))}" target="_blank" rel="noopener" class="facility-news-title">${title}</a>${newsArchiveHtml(n)}`
                            : `<span class="facility-news-title">${title}</span>`;
                        const metaParts = [];
                        if (n.publication_name) metaParts.push(escapeHtml(n.publication_name));
                        if (n.publication_date) metaParts.push(escapeHtml(formatNewsDate(n.publication_date)));
                        const metaHtml = metaParts.length
                            ? `<div class="facility-news-meta">${metaParts.join(' &middot; ')}</div>`
                            : '';
                        return `<li class="facility-news-item">${titleHtml}${metaHtml}</li>`;
                    }).join('');
                    newsSectionHtml = renderDetailSection(
                        `News (${linkedNews.length})`,
                        `<ul class="facility-news-list">${newsItemsHtml}</ul>`,
                        'facility-news-section'
                    );
                }

                // Lawsuits: linked_lawsuits[] is attached the same way (see
                // kop_attach_linked_lawsuits_to_projects in inc/database.php).
                // On-card strip + expanded section, mirroring tti-program-index.js.
                const linkedLawsuits = Array.isArray(facility.linked_lawsuits) ? facility.linked_lawsuits : [];
                let lawsuitStripHtml = '';
                let lawsuitSectionHtml = '';
                if (linkedLawsuits.length > 0) {
                    // Lawsuit statuses: KOP Tools > Dropdown Lists (window.KOP_CHOICE_LISTS); this copy is the fallback.
                    const lawsuitStatusLabels = (function () {
                        const list = window.KOP_CHOICE_LISTS && window.KOP_CHOICE_LISTS['lawsuit-statuses'];
                        const out = list ? {} : {
                            filed: 'Filed', in_progress: 'In progress', settled: 'Settled',
                            dismissed: 'Dismissed', ruling: 'Ruling issued', appeal: 'On appeal', closed: 'Closed'
                        };
                        (list || []).forEach(s => { out[s.value] = s.label; });
                        out.unknown = '';
                        return out;
                    })();
                    const formatLawsuitDate = value => {
                        if (!value) return '';
                        const ts = Date.parse(value);
                        if (isNaN(ts)) return value;
                        return new Date(ts).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
                    };
                    const lawsuitMetaFor = l => {
                        const parts = [];
                        if (l.case_number) parts.push(escapeHtml(l.case_number));
                        if (l.court) parts.push(escapeHtml(l.court));
                        if (l.filing_date) parts.push('Filed ' + escapeHtml(formatLawsuitDate(l.filing_date)));
                        if (lawsuitStatusLabels[l.status]) parts.push(escapeHtml(lawsuitStatusLabels[l.status]));
                        if (l.settlement_amount) parts.push('Settlement: ' + escapeHtml(l.settlement_amount));
                        return parts;
                    };
                    const lawsuitItemsHtml = linkedLawsuits.map(l => {
                        const title = `<span class="facility-news-title">${escapeHtml(l.case_name || '(unnamed case)')}</span>`;
                        const meta = lawsuitMetaFor(l);
                        const summary = l.summary ? `<div class="facility-lawsuit-summary">${escapeHtml(l.summary)}</div>` : '';
                        return `<li class="facility-news-item facility-lawsuit-item">${title}${meta.length ? `<div class="facility-news-meta">${meta.join(' &middot; ')}</div>` : ''}${summary}</li>`;
                    }).join('');
                    lawsuitSectionHtml = renderDetailSection(
                        `Lawsuits (${linkedLawsuits.length})`,
                        `<ul class="facility-news-list facility-lawsuit-list">${lawsuitItemsHtml}</ul>`,
                        'facility-lawsuits-section'
                    );

                    const latestLawsuit = linkedLawsuits[0];
                    const latestLawsuitMeta = lawsuitMetaFor(latestLawsuit).slice(0, 2);
                    const moreLawsuits = linkedLawsuits.length - 1;
                    lawsuitStripHtml = `<div class="facility-latest-news facility-lawsuit-strip">
                            <span class="facility-latest-news-label">Lawsuit</span>
                            <span class="facility-latest-news-title">${escapeHtml(latestLawsuit.case_name || '(unnamed case)')}</span>
                            ${latestLawsuitMeta.length ? `<span class="facility-latest-news-meta">${latestLawsuitMeta.join(' &middot; ')}</span>` : ''}
                            ${moreLawsuits > 0 ? `<span class="facility-latest-news-more">+${moreLawsuits} more below</span>` : ''}
                        </div>`;
                }

                // Deaths on record (attached as memorials[] by the server, see
                // kop_attach_memorials_to_projects in inc/database.php). Same
                // strip + section treatment as lawsuits, mirroring tti-program-index.js.
                const memorialItems = Array.isArray(facility.memorials) ? facility.memorials : [];
                let memorialStripHtml = '';
                let memorialSectionHtml = '';
                if (memorialItems.length > 0) {
                    const formatMemorialDate = (value, precision) => {
                        if (!value) return '';
                        const ts = Date.parse(value);
                        if (isNaN(ts)) return value;
                        const d = new Date(ts);
                        if (precision === 'year') return String(d.getUTCFullYear());
                        if (precision === 'unknown') return `around ${d.getUTCFullYear()}`;
                        if (precision === 'month') return d.toLocaleDateString(undefined, { year: 'numeric', month: 'long', timeZone: 'UTC' });
                        return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' });
                    };
                    const memorialMetaFor = m => {
                        const parts = [];
                        if (m.age !== null && m.age !== undefined && m.age !== '') parts.push(`Age ${escapeHtml(String(m.age))}`);
                        const when = formatMemorialDate(m.date_of_death, m.date_precision);
                        if (when) parts.push(escapeHtml(when));
                        if (m.location) parts.push(escapeHtml(m.location));
                        return parts;
                    };
                    const memorialItemsHtml = memorialItems.map(m => {
                        const title = `<span class="facility-news-title">${escapeHtml(m.name || 'Name withheld')}</span>`;
                        const meta = memorialMetaFor(m);
                        const cause = m.cause_of_death ? `<div class="facility-lawsuit-summary">${escapeHtml(m.cause_of_death)}</div>` : '';
                        const links = [];
                        if (m.source_url) links.push(`<a href="${escapeAttribute(m.source_url)}" target="_blank" rel="noopener">${escapeHtml(m.source_name || 'Source')}</a>`);
                        if (m.kop_url) links.push(`<a href="${escapeAttribute(m.kop_url)}">On Kids Over Profits</a>`);
                        return `<li class="facility-news-item facility-memorial-item">${title}${meta.length ? `<div class="facility-news-meta">${meta.join(' &middot; ')}</div>` : ''}${cause}${links.length ? `<div class="facility-news-meta">${links.join(' &middot; ')}</div>` : ''}</li>`;
                    }).join('');
                    memorialSectionHtml = renderDetailSection(
                        `Deaths on record (${memorialItems.length})`,
                        `<ul class="facility-news-list facility-memorial-list">${memorialItemsHtml}</ul>`,
                        'facility-memorial-section'
                    );

                    const latestMemorial = memorialItems[0];
                    const latestMemorialMeta = memorialMetaFor(latestMemorial).slice(0, 2);
                    const moreMemorials = memorialItems.length - 1;
                    memorialStripHtml = `<div class="facility-latest-news facility-memorial-strip">
                            <span class="facility-latest-news-label">Death on record</span>
                            <span class="facility-latest-news-title">${escapeHtml(latestMemorial.name || 'Name withheld')}</span>
                            ${latestMemorialMeta.length ? `<span class="facility-latest-news-meta">${latestMemorialMeta.join(' &middot; ')}</span>` : ''}
                            ${moreMemorials > 0 ? `<span class="facility-latest-news-more">+${moreMemorials} more below</span>` : ''}
                        </div>`;
                }

                // Suppress keys already shown in the header / facts / notes
                const suppressedFieldKeys = new Set([
                    'identification.name', 'identification.currentName', 'identification.popularName', 'popularName',
                    'name', 'programName', 'facilityName', 'title', 'program_name', 'facility_name',
                    'identification.otherNames', 'otherNames',
                    'identification.pastNames', 'pastNames',
                    'identification.formerNames', 'formerNames',
                    'identification.currentOperator', 'currentOperator', 'current_operator',
                    'identification.currentOwner', 'identification.currentOwners',
                    'identification.current_owner', 'identification.current_owners',
                    'identification.currentOwnership', 'identification.current_ownership',
                    'currentOwner', 'currentOwners', 'current_owner', 'current_owners',
                    'currentOwnership', 'current_ownership',
                    'location', 'address', 'cityState', 'city_state', 'fullAddress', 'full_address',
                    'city', 'state', 'locationCity', 'location_city', 'locationState', 'location_state',
                    'operatingPeriod.status', 'status',
                    'yearsOfOperation', 'operatingPeriod.yearsOfOperation', 'yearsActive', 'years_active', 'operating_period_text',
                    'founded', 'yearFounded', 'opened', 'startYear', 'year_founded', 'start_year',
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
                    // Internal database identifiers, slugs, and timestamps
                    if (/(^|\.)(facility_?id|location_?id|referrer_?id|source_?project_?id|project_?id|post_?id|wp_?id|master_?id|row_?id|record_?id|parent_?id|document_?folder_?id|_?id|slug|guid|uuid|created_?at|updated_?at|modified_?at|date_?added|date_?modified|sort_?order)$/.test(lower)) return true;
                    return false;
                };

                // Build remaining facility data ("More details")
                let otherFacilityData = '';
                const renderItemFac = (item) => {
                    if (isValueEmpty(item)) return '';
                    if (typeof item === 'boolean') return item ? 'Yes' : '';
                    if (typeof item === 'string') return isValueEmpty(item) ? '' : escapeHtml(item);
                    if (typeof item === 'number') return escapeHtml(String(item));
                    if (typeof item === 'object' && !Array.isArray(item)) {
                        if (item.url && typeof item.url === 'string' && (item.url.startsWith('http') || item.url.startsWith('/'))) {
                            const label = item.displayText || item.name || item.text || item.url;
                            return `<a href="${escapeAttribute(item.url)}" target="_blank" rel="noopener">${escapeHtml(label)}</a>`;
                        }
                        const parts = [];
                        Object.entries(item).forEach(([k, v]) => {
                            if (!isValueEmpty(v) && (k === 'name' || k === 'value' || k === 'text' || k !== 'role' || v.trim())) parts.push(escapeHtml(v));
                        });
                        return parts.join(' - ');
                    }
                    return escapeHtml(String(item));
                };

                const renderAllObjectFieldsFac = (obj, prefix = '', depth = 0) => {
                    if (!obj || typeof obj !== 'object' || depth > 3) return [];
                    const fields = [];
                    const skipFullKeys = [
                        'resources', 'fieldNotes', 'linked_news', 'linked_lawsuits', 'facility_id', 'profile_url',
                        'memorials', // Rendered in the dedicated Deaths on record section
                        'inspection_stats', // Rendered in At a glance
                        'research', // Tagged documents, listed on the program index and facility pages
                        // Internal provenance metadata recorded when a facility is
                        // aggregated into a location project (see api/save-master.php).
                        // The operator is already shown in the header subtext.
                        'sourceOperator', 'source_operator',
                        'sourceProject', 'source_project',
                        'sourceProjectId', 'source_project_id',
                        'sourceCategory', 'source_category'
                    ];
                    Object.keys(obj).forEach(key => {
                        const fullKey = prefix ? `${prefix}.${key}` : key;
                        const value = obj[key];
                        if (skipFullKeys.includes(fullKey)) return;
                        if (isValueEmpty(value)) return;
                        if (Array.isArray(value)) {
                            if (value.length > 0 && !value.every(isValueEmpty)) fields.push({ key: fullKey, label: formatFieldLabel(fullKey), value: value, isList: true });
                        } else if (typeof value === 'object' && Object.keys(value).length > 0) {
                            fields.push(...renderAllObjectFieldsFac(value, fullKey, depth + 1));
                        } else if (typeof value === 'boolean') {
                            if (value) fields.push({ key: fullKey, label: formatFieldLabel(fullKey), value: 'Yes' });
                        } else {
                            const textValue = cleanText(value);
                            if (textValue && !isValueEmpty(textValue)) fields.push({ key: fullKey, label: formatFieldLabel(fullKey), value: textValue });
                        }
                    });
                    return fields;
                };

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
                        if (validItems.length > 1 || typeof validItems[0] === 'object' || ['certifications', 'licensing', 'memberships'].some(k => field.key.toLowerCase().includes(k))) {
                            isMultiColumn = true;
                        }
                        const isUrlList = validItems.some(item => typeof item === 'string' && (item.startsWith('http://') || item.startsWith('https://')));
                        if (isUrlList) {
                            // Archived copy first, live site only through /go/
                            // (js/shared/program-links.js).
                            renderedValue = validItems.map(url => {
                                if (typeof url !== 'string') return '';
                                return (window.KOP && window.KOP.programLinks) ? window.KOP.programLinks.html(url, { max: 50 }) : escapeHtml(url);
                            }).filter(Boolean).join('<br>');
                        } else {
                            renderedValue = validItems.map(item => renderItemFac(item)).filter(Boolean).join(', ');
                            if (isMultiColumn && typeof validItems[0] === 'object') {
                                renderedValue = validItems.map(item => `<div class="list-item">${renderItemFac(item)}</div>`).join('');
                            }
                        }
                    } else {
                        renderedValue = escapeHtml(field.value);
                    }
                    if (!renderedValue || isValueEmpty(renderedValue)) return;
                    const rowClass = isMultiColumn ? 'field-row full-width-grid' : 'field-row';
                    otherFacilityData += `<div class="${rowClass}"><span class="field-label">${escapeHtml(field.label)}</span><span class="field-value">${renderedValue}</span></div>`;
                    otherFacilityData += renderInlineFieldNotes(field.key, fieldNotes, usedFieldNoteKeys);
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

                const additionalDetailsHtml = otherFacilityData
                    ? renderDetailSection('More details', `<div class="facility-detail-grid">${otherFacilityData}</div>`, 'facility-additional-section')
                    : '';

                // Materials on file, from the shared catalog in
                // js/shared/facility-resources.js. Only materials we hold render;
                // the newsDetails / pressReleasesDetails text comes through as
                // inline detail, and the free-text notes box keeps its own row.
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

                // Documents (FileBird)
                let documentsSectionHtml = '';
                if (matchingFolder) {
                    const documentsHtml = `
                        <div class="field-row full-width-grid facility-document-row" id="documents-${matchingFolder.id}" data-documents-container="true">
                            <span class="field-value doc-library-btn-wrap">
                                <button type="button" class="kop-doc-button doc-library-button" data-folder-id="${matchingFolder.id}" data-container-id="documents-${matchingFolder.id}">
                                    ${kopIcon('folder-open')} View Document Library
                                </button>
                            </span>
                        </div>`;
                    documentsSectionHtml = renderDetailSection('Documents', `<div class="facility-detail-grid">${documentsHtml}</div>`, 'facility-documents-section');
                }

                // Only render the "Learn more" disclosure when there is expanded
                // content behind it. A card with nothing to expand keeps just the
                // submission button, so thin records still have a way in.
                const submitInfoRowHtml = `
                                    <div class="kop-submit-info-row">
                                        <button type="button" class="kop-submit-info-btn" data-kop-submit-type="facility" data-kop-submit-name="${escapeAttribute(facilityHeaderRaw || '')}">Submit info about this facility</button>
                                    </div>`;
                const facilityExtraContent = [
                    factsHtml,
                    notesHtml,
                    newsSectionHtml,
                    lawsuitSectionHtml,
                    memorialSectionHtml,
                    resourcesSectionHtml,
                    documentsSectionHtml,
                    additionalDetailsHtml,
                    fieldNotesSectionHtml
                ].join('');
                const facilityDetailsHtml = facilityExtraContent.trim() !== ''
                    ? `<div class="facility-details">
                            <details class="facility-expanded-info">
                                <summary><span class="closed-text">+ Learn more</span><span class="open-text">- Collapse details</span></summary>
                                <div class="facility-extra-content">
                                    ${facilityExtraContent}
                                    ${submitInfoRowHtml}
                                </div>
                            </details>
                        </div>`
                    : `<div class="facility-details facility-details-empty">${submitInfoRowHtml}</div>`;

                contentHtml += `
                    <div class="facility-card status-${statusClass}" data-facility="${facilityDatasetName}" data-status="${statusClass}" data-kop-bug-feature="location-index/facility-card" data-kop-bug-label="Facility: ${facilityDatasetName}">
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
                        ${lawsuitStripHtml}
                        ${memorialStripHtml}
                        ${facilityDetailsHtml}
                    </div>
                `;
            });
            contentHtml += `</div>`;
            return contentHtml;
    }

    // Events
    let searchDebounce = null;
    searchInput.addEventListener('input', () => {
        clearTimeout(searchDebounce);
        searchDebounce = setTimeout(filterAndRender, 150);
    });
    typeFilter.addEventListener('change', filterAndRender);
    sortBy.addEventListener('change', filterAndRender);
    clearSearchBtn.addEventListener('click', function() {
        searchInput.value = '';
        typeFilter.value = '';
        searchInput.dispatchEvent(new Event('input'));
    });

    fetchData();
}

let locationIndexStarted = false;
function startLocationIndex() {
    if (locationIndexStarted) return;
    locationIndexStarted = true;
    initLocationIndex();
}
document.addEventListener('kop:location-tab-shown', startLocationIndex);
document.addEventListener('DOMContentLoaded', function() {
    const panel = document.getElementById('kop-dir-panel-location');
    if (panel && !panel.hidden) startLocationIndex();
});

})();
