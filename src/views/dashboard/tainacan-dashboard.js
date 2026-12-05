// Checks if document is loaded
const tainacanDashboardPerformWhenDocumentIsLoaded = callback => {
    if (/comp|inter|loaded/.test(document.readyState))
        callback();
    else
        document.addEventListener('DOMContentLoaded', callback, false);
}

// Initialize the dashboard settings
tainacanDashboardPerformWhenDocumentIsLoaded(() => {
    tainacanSetupDashboardSettings();
    tainacanAjaxFetchNews();
    tainacanSetupThemeSupportNotice();
    tainacanSetupCollectionsSection();
});

function tainacanSetupThemeSupportNotice() {
    const notice = document.getElementById('tainacan-theme-support-notice');
    if ( !notice )
        return;

    const content = notice.querySelector('.tainacan-theme-support-notice__content');
    const dismissButton = notice.querySelector('.tainacan-theme-support-notice__dismiss');
    const restoreButton = notice.querySelector('.tainacan-theme-support-notice__restore');

    const toggleNotice = ( shouldRestore ) => {
        dismissButton.disabled = true;
        restoreButton.disabled = true;

        const data = new URLSearchParams();
        data.append('action', 'tainacan_dismiss_theme_support_notice');
        data.append('_nonce', notice.dataset.nonce);
        data.append('restore', shouldRestore ? '1' : '0');

        fetch(tainacan_dashboard.ajax_url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: data
        })
            .then(response => response.json())
            .then(response => {
                if ( !response.success )
                    throw new Error('The request was refused.');

                content.hidden = !shouldRestore;
                restoreButton.hidden = shouldRestore;
            })
            .catch(error => console.error('Error changing the theme support notice:', error))
            .finally(() => {
                dismissButton.disabled = false;
                restoreButton.disabled = false;

                // The button that had the focus may be hidden now
                ( shouldRestore ? dismissButton : restoreButton ).focus();
            });
    };

    dismissButton.addEventListener('click', () => toggleNotice(false));
    restoreButton.addEventListener('click', () => toggleNotice(true));
}

/**
 * Saves dashboard options in the same user meta the rest of the admin uses.
 * 'tainacan_user' is printed by the navigation menu script.
 */
function tainacanSaveDashboardPrefs( newPrefs ) {
    if ( typeof tainacan_user === 'undefined' || !tainacan_user.nonce || !tainacan_user.wp_api_url )
        return;

    let prefs = {};
    try {
        prefs = JSON.parse(tainacan_user.prefs);
    } catch {
        // The meta is an empty string until something is saved
    }
    if ( !prefs || typeof prefs !== 'object' || Array.isArray(prefs) )
        prefs = {};

    tainacan_user.prefs = JSON.stringify({ ...prefs, ...newPrefs });

    fetch(tainacan_user.wp_api_url + 'users/me', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': tainacan_user.nonce
        },
        body: JSON.stringify({ meta: { tainacan_prefs: tainacan_user.prefs } })
    })
        .then(response => {
            if ( !response.ok )
                throw new Error('Network response was not ok');
        })
        .catch(error => console.error('Error saving the dashboard preferences:', error));
}

/**
 * Search, sorting, view mode and pinning of the collections section.
 * The server already prints the list sorted; this only reacts to changes.
 */
function tainacanSetupCollectionsSection() {
    const section = document.getElementById('tainacan-dashboard-collections');
    const controls = section ? section.querySelector('.tainacan-dashboard-collections__controls') : null;
    if ( !controls )
        return;

    const list = section.querySelector('.tainacan-dashboard-collections__list');
    const status = section.querySelector('.tainacan-dashboard-collections__status');
    const searchInput = controls.querySelector('#tainacan-dashboard-collections-search');
    const orderSelect = controls.querySelector('#tainacan-dashboard-collections-order');
    const viewButtons = [ ...controls.querySelectorAll('[data-view]') ];

    // Lower case and without accents, so that "memoria" finds "Memória"
    const normalize = ( text ) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    let collator;
    try {
        collator = new Intl.Collator(tainacan_dashboard.locale, { numeric: true, sensitivity: 'base' });
    } catch {
        // WordPress has locales that are not valid language tags, such as de_DE_formal
        collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });
    }

    const collections = [ ...list.children ].map(element => {
        const description = element.querySelector('.tainacan-dashboard-card-description');
        return {
            element,
            id: Number(element.dataset.collectionId),
            name: element.dataset.name,
            itemsCount: Number(element.dataset.itemsCount),
            created: Number(element.dataset.created),
            searchable: normalize(element.dataset.name + ' ' + ( description ? description.textContent : '' )),
            pinButton: element.querySelector('.tainacan-dashboard-collection__pin')
        };
    });

    const isPinned = ( collection ) => collection.pinButton.getAttribute('aria-pressed') === 'true';

    // Same rules as Dashboard::sort_collection_cards()
    const comparators = {
        'name-asc': () => 0,
        'name-desc': ( a, b ) => collator.compare(b.name, a.name),
        'newest': ( a, b ) => b.created - a.created,
        'oldest': ( a, b ) => a.created - b.created,
        'most-items': ( a, b ) => b.itemsCount - a.itemsCount
    };

    const sortCollections = () => {
        const comparator = comparators[orderSelect.value] || comparators['name-asc'];
        collections.sort(( a, b ) =>
            ( isPinned(b) - isPinned(a) ) || comparator(a, b) || collator.compare(a.name, b.name)
        );
        list.append(...collections.map(({ element }) => element));
    };

    const filterCollections = () => {
        const words = normalize(searchInput.value).split(/\s+/).filter(Boolean);
        let found = 0;

        collections.forEach(({ element, searchable }) => {
            const matches = words.every(word => searchable.includes(word));
            element.hidden = !matches;
            found += matches ? 1 : 0;
        });

        status.textContent = words.length
            ? tainacan_dashboard.collections_found_message.replace('%1$s', found).replace('%2$s', collections.length)
            : '';
    };

    searchInput.addEventListener('input', filterCollections);

    searchInput.addEventListener('keydown', event => {
        if ( event.key !== 'Enter' )
            return;

        // Enter opens the collection when the search leaves only one
        const visibleCollections = collections.filter(({ element }) => !element.hidden);
        const link = visibleCollections.length === 1 ? visibleCollections[0].element.querySelector('h3 a') : null;
        if ( link )
            link.click();
    });

    orderSelect.addEventListener('change', () => {
        sortCollections();
        tainacanSaveDashboardPrefs({ dashboard_collections_order: orderSelect.value });
    });

    viewButtons.forEach(button => button.addEventListener('click', () => {
        const view = button.dataset.view;
        viewButtons.forEach(aButton => aButton.setAttribute('aria-pressed', String(aButton === button)));
        section.classList.toggle('is-list-view', view === 'list');
        section.classList.toggle('is-cards-view', view !== 'list');
        tainacanSaveDashboardPrefs({ dashboard_collections_view: view });
    }));

    collections.forEach(collection => {
        collection.pinButton.hidden = false;
        collection.pinButton.addEventListener('click', () => {
            collection.pinButton.setAttribute('aria-pressed', String(!isPinned(collection)));
            collection.pinButton.title = isPinned(collection) ? tainacan_dashboard.unpin_title : tainacan_dashboard.pin_title;
            sortCollections();

            // Moving the element in the page takes the focus away from its button
            collection.pinButton.focus();
            tainacanSaveDashboardPrefs({ dashboard_pinned_collections: collections.filter(isPinned).map(({ id }) => id) });
        });

        // The list view shows only the icons of these links
        collection.element.querySelectorAll('.tainacan-dashboard-card-list a').forEach(link => {
            const text = link.querySelector('.text');
            if ( text && !link.title )
                link.title = ( text.firstChild ? text.firstChild.textContent : '' ).trim();
        });
    });

    controls.hidden = false;
}

function tainacanSetupDashboardSettings() {
    if ( tainacan_dashboard.disable_cards_sorting ) {
        document.querySelectorAll('#tainacan-dashboard-app .postbox').forEach(postbox => postbox.classList.add('not-sortable') );
        jQuery(function($) {
            $(".meta-box-sortables").sortable({
                cancel:".not-sortable",
            });
        });
    }
}

function tainacanAjaxFetchNews() {

    if ( tainacan_dashboard.disable_news_card )
        return;

    const newsContainer = document.getElementById('tainacan-dashboard-news');
    if ( !newsContainer || newsContainer.offsetParent === null)
        return;

    const data = new URLSearchParams();
    data.append('action', 'tainacan_fetch_dashboard_news');
    data.append('_nonce', tainacan_dashboard.nonce);

    fetch(tainacan_dashboard.ajax_url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: data
    })
        .then(response => response.json())
        .then(response => {
            if (response.success)
                newsContainer.innerHTML = response.data.html;
            else
                newsContainer.innerHTML = '<p>' + response.data.message + '</p>';
        })
        .catch(error => {
            console.error('Error fetching dashboard news:', error);
            
            // Escape the error_message to prevent injection
            const p = document.createElement('p');
            p.textContent = tainacan_dashboard.error_message;
            newsContainer.innerHTML = '';
            newsContainer.appendChild(p);
        });
}