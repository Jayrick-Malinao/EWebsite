const invalidSearchCharacters = /[^\p{L}\p{M}\s.'’,\-]/gu;

document.querySelectorAll('[data-search-autocomplete]').forEach((input, inputIndex) => {
    const form = input.form;
    const container = input.parentElement;
    const resultsSelector = input.dataset.searchResults;
    const results = resultsSelector ? document.querySelector(resultsSelector) : null;
    const list = document.createElement('ul');
    const status = document.createElement('p');
    let timer;
    let controller;
    let activeIndex = -1;
    let allowSuggestions = false;
    let interacting = false;

    list.id = `search-suggestions-${inputIndex}`;
    list.className = 'search-autocomplete-list';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', 'Search suggestions');
    list.hidden = true;
    status.id = `search-autocomplete-status-${inputIndex}`;
    status.className = 'sr-only';
    status.setAttribute('role', 'status');
    container.append(list, status);

    input.autocomplete = 'off';
    input.maxLength = 255;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-describedby', status.id);
    if (!input.hasAttribute('aria-label') && !input.labels?.length) {
        input.setAttribute('aria-label', input.placeholder);
    }

    function setStatus(message, visible = false) {
        status.className = visible ? 'search-autocomplete-status' : 'sr-only';
        status.textContent = message;
    }

    function closeSuggestions() {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        activeIndex = -1;
    }

    function showSuggestions(documentFragment) {
        list.replaceChildren();
        const seen = new Set();
        const search = input.value.trim().toLocaleLowerCase();

        documentFragment.querySelectorAll('[data-autocomplete-name]').forEach((row) => {
            const values = [row.dataset.autocompleteName, ...JSON.parse(row.dataset.autocompleteValues || '[]')];
            values.forEach((value, index) => {
                const name = value?.trim();
                const key = name?.toLocaleLowerCase();
                if (!name || name !== name.replace(invalidSearchCharacters, '') || !key.includes(search) || seen.has(key)) {
                    return;
                }
                seen.add(key);
                const option = document.createElement('li');
                option.id = `${list.id}-option-${seen.size}`;
                option.dataset.name = name;
                option.className = 'search-autocomplete-option';
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');

                const label = document.createElement('span');
                label.className = 'search-autocomplete-name';
                label.textContent = name;
                option.append(label);
                if (index === 0 && row.dataset.autocompleteDetail) {
                    const detail = document.createElement('span');
                    detail.className = 'search-autocomplete-detail';
                    detail.textContent = row.dataset.autocompleteDetail;
                    option.append(detail);
                }
                list.append(option);
            });
        });

        if (list.children.length && allowSuggestions && document.activeElement === input) {
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }
        return list.children.length;
    }

    function search(showDropdown, restricted = false) {
        allowSuggestions = showDropdown;
        closeSuggestions();
        clearTimeout(timer);
        controller?.abort();

        if (!input.value.trim() && !results) {
            setStatus(restricted ? 'Use letters and name punctuation only.' : '', restricted);
            return;
        }

        setStatus(restricted ? 'Use letters and name punctuation only.' : 'Searching...', restricted);
        timer = setTimeout(async () => {
            const request = new AbortController();
            controller = request;
            const url = new URL(form.action);
            url.search = new URLSearchParams(new FormData(form)).toString();

            try {
                const response = await fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    signal: request.signal,
                });
                if (!response.ok || response.redirected) {
                    throw new Error('Unable to load search suggestions.');
                }

                const html = await response.text();
                const page = new DOMParser().parseFromString(html, 'text/html');
                const newResults = resultsSelector ? page.querySelector(resultsSelector) : null;
                if (resultsSelector && (!results || !newResults)) {
                    throw new Error('Search results were not found.');
                }
                if (request.signal.aborted) {
                    return;
                }
                if (results) {
                    results.innerHTML = newResults.innerHTML;
                    window.history.replaceState(null, '', url);
                }

                const count = input.value.trim() ? showSuggestions(page) : 0;
                setStatus(restricted ? 'Use letters and name punctuation only.' : `${count} suggestions available.`, restricted);
            } catch (error) {
                if (request.signal.aborted) {
                    return;
                }
                console.error('Autocomplete search failed:', error);
                setStatus('Unable to load suggestions. Press Search to try again.', true);
            }
        }, 300);
    }

    function handleInput() {
        const original = input.value;
        const position = input.selectionStart;
        const sanitized = original.replace(invalidSearchCharacters, '');
        if (original !== sanitized) {
            input.value = sanitized;
            if (position !== null) {
                const newPosition = original.slice(0, position).replace(invalidSearchCharacters, '').length;
                input.setSelectionRange(newPosition, newPosition);
            }
        }
        search(true, original !== sanitized);
    }

    input.addEventListener('input', (event) => {
        if (!event.isComposing) {
            handleInput();
        }
    });
    input.addEventListener('compositionend', handleInput);

    function selectOption(option) {
        input.value = option.dataset.name;
        closeSuggestions();
        if (results) {
            search(false);
            input.focus();
        } else {
            clearTimeout(timer);
            controller?.abort();
            form.requestSubmit();
        }
    }

    input.addEventListener('keydown', (event) => {
        if (event.isComposing) {
            return;
        }
        const options = list.querySelectorAll('[role="option"]');
        if (event.key === 'Escape') {
            allowSuggestions = false;
            closeSuggestions();
        } else if (!list.hidden && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
            event.preventDefault();
            if (activeIndex >= 0) {
                options[activeIndex].setAttribute('aria-selected', 'false');
            }
            activeIndex = event.key === 'ArrowDown'
                ? (activeIndex + 1) % options.length
                : (activeIndex <= 0 ? options.length - 1 : activeIndex - 1);
            const option = options[activeIndex];
            option.setAttribute('aria-selected', 'true');
            option.scrollIntoView({ block: 'nearest' });
            input.setAttribute('aria-activedescendant', option.id);
        } else if (event.key === 'Enter' && !list.hidden && activeIndex >= 0) {
            event.preventDefault();
            selectOption(options[activeIndex]);
        }
    });

    list.addEventListener('pointerdown', (event) => {
        interacting = true;
        if (event.pointerType === 'mouse') {
            event.preventDefault();
        }
    });
    function endInteraction() {
        if (!interacting) {
            return;
        }
        setTimeout(() => {
            interacting = false;
            if (document.activeElement !== input) {
                allowSuggestions = false;
                closeSuggestions();
            }
        }, 0);
    }
    document.addEventListener('pointerup', endInteraction);
    document.addEventListener('pointercancel', endInteraction);
    list.addEventListener('click', (event) => {
        const option = event.target.closest('[role="option"]');
        if (option && !list.hidden) {
            selectOption(option);
        }
    });
    input.addEventListener('blur', () => {
        if (!interacting) {
            allowSuggestions = false;
            closeSuggestions();
        }
    });
});
