<style>
    /* Active row in the item-description suggestion list. */
    #itemSuggestionList [data-suggestion-index].is-active { background: #f0fdfa; }
    #itemSuggestionList [data-suggestion-index].is-active .suggestion-name { color: #0f766e; }
</style>

@push('scripts')
<script>
    // Item description suggestions.
    //
    // As staff type an item description on the project form, search the item
    // catalog for items already used on a project and offer them as a
    // dropdown. Picking one fills the row's description, category, unit and
    // box size — quantities and prices stay exactly as the user typed them.
    (function () {
        'use strict';

        var rowsContainer = document.getElementById('itemRows');
        var endpoint = rowsContainer && rowsContainer.dataset ? rowsContainer.dataset.suggestionsUrl : null;

        if (!rowsContainer || !endpoint) {
            return;
        }

        var DEBOUNCE_MS = 180;
        var MIN_CHARS = 1;

        // One shared panel, positioned under whichever description field is
        // active. A single panel avoids cloning issues when rows are added.
        var panel = document.createElement('div');
        panel.id = 'itemSuggestionPanel';
        panel.className = 'hidden fixed z-[80] w-80 overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xl';
        panel.setAttribute('role', 'listbox');
        panel.setAttribute('aria-label', 'Previously used items');

        var list = document.createElement('div');
        list.id = 'itemSuggestionList';
        list.className = 'overflow-y-auto py-1';
        panel.appendChild(list);
        document.body.appendChild(panel);

        var activeInput = null;
        var activeIndex = -1;
        var results = [];
        var debounceTimer = null;
        var controller = null;
        var requestSeq = 0;

        function isDescriptionInput(el) {
            return !!el
                && el.matches
                && el.matches('input[name$="[description]"]')
                && rowsContainer.contains(el);
        }

        function initInput(input) {
            input.setAttribute('autocomplete', 'off');
            input.setAttribute('role', 'combobox');
            input.setAttribute('aria-autocomplete', 'list');
            input.setAttribute('aria-controls', 'itemSuggestionList');
            input.setAttribute('aria-expanded', 'false');
        }

        function focusInput(input) {
            activeInput = input;

            if (!input.hasAttribute('aria-controls')) {
                initInput(input);
            }
        }

        function syncExpanded(open) {
            if (activeInput) {
                activeInput.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
        }

        function close() {
            requestSeq++;
            clearTimeout(debounceTimer);
            debounceTimer = null;
            results = [];
            activeIndex = -1;
            list.innerHTML = '';
            panel.classList.add('hidden');
            syncExpanded(false);

            if (activeInput) {
                activeInput.removeAttribute('aria-activedescendant');
            }
        }

        function positionPanel() {
            if (!activeInput || panel.classList.contains('hidden')) {
                return;
            }

            var rect = activeInput.getBoundingClientRect();
            var gap = 4;
            var viewportWidth = window.innerWidth || document.documentElement.clientWidth || 0;
            var viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
            var width = Math.max(rect.width, 340);
            var left = Math.min(Math.max(8, rect.left), Math.max(8, viewportWidth - width - 8));
            var below = viewportHeight - rect.bottom - gap - 8;
            var above = rect.top - gap - 8;
            var placeAbove = below < 140 && above > below;

            panel.style.width = width + 'px';
            panel.style.left = left + 'px';

            if (placeAbove) {
                panel.style.top = 'auto';
                panel.style.bottom = (viewportHeight - rect.top + gap) + 'px';
                list.style.maxHeight = Math.max(96, Math.min(320, above)) + 'px';
            } else {
                panel.style.top = (rect.bottom + gap) + 'px';
                panel.style.bottom = 'auto';
                list.style.maxHeight = Math.max(96, Math.min(320, below)) + 'px';
            }
        }

        function setActive(index) {
            activeIndex = index;

            var options = list.querySelectorAll('[data-suggestion-index]');
            options.forEach(function (option, optionIndex) {
                var active = optionIndex === index;
                option.classList.toggle('is-active', active);
                option.setAttribute('aria-selected', active ? 'true' : 'false');

                if (active && option.scrollIntoView) {
                    option.scrollIntoView({ block: 'nearest' });
                }
            });

            if (activeInput && options[index]) {
                activeInput.setAttribute('aria-activedescendant', options[index].id);
            }
        }

        function render(items) {
            list.innerHTML = '';
            results = items;
            activeIndex = -1;

            if (results.length === 0) {
                close();
                return;
            }

            results.forEach(function (item, index) {
                var option = document.createElement('button');
                option.type = 'button';
                option.id = 'itemSuggestionOption' + index;
                option.dataset.suggestionIndex = String(index);
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.tabIndex = -1;
                option.className = 'flex w-full items-start gap-3 px-3 py-2 text-left transition-colors hover:bg-teal-50';

                var main = document.createElement('span');
                main.className = 'min-w-0 flex-1';

                var name = document.createElement('span');
                name.className = 'suggestion-name block truncate text-sm font-semibold text-gray-800';
                name.textContent = item.name || '';

                var metaBits = [
                    item.category,
                    item.unit,
                    item.box_size ? 'Box of ' + item.box_size : null,
                ].filter(Boolean);

                var meta = document.createElement('span');
                meta.className = 'mt-0.5 block truncate text-[11px] text-gray-500';
                meta.textContent = metaBits.join(' · ');

                main.appendChild(name);
                main.appendChild(meta);
                option.appendChild(main);

                if (item.usage_count) {
                    var used = document.createElement('span');
                    used.className = 'shrink-0 pt-0.5 text-[10px] font-semibold uppercase tracking-wide text-gray-400';
                    used.textContent = 'Used ' + item.usage_count + '×';
                    option.appendChild(used);
                }

                list.appendChild(option);
            });

            panel.classList.remove('hidden');
            syncExpanded(true);
            if (activeInput) {
                activeInput.removeAttribute('aria-activedescendant');
            }
            positionPanel();
        }

        function setRowField(row, field, value) {
            var fieldEl = row.querySelector('[name$="[' + field + ']"]');

            if (fieldEl) {
                fieldEl.value = value === null || value === undefined ? '' : String(value);
            }
        }

        function select(index) {
            var item = results[index];
            var input = activeInput;

            if (!item || !input || !input.closest) {
                close();
                return;
            }

            var row = input.closest('.item-row');

            if (!row) {
                close();
                return;
            }

            input.value = item.name || '';

            var category = row.querySelector('select[name$="[category]"]');
            if (category) {
                var wanted = String(item.category || '').toLowerCase();
                var matched = false;

                for (var i = 0; i < category.options.length; i++) {
                    if (String(category.options[i].value).toLowerCase() === wanted) {
                        category.value = category.options[i].value;
                        matched = true;
                        break;
                    }
                }

                if (!matched) {
                    category.value = '';
                }
            }

            setRowField(row, 'unit', item.unit);
            setRowField(row, 'box_size', item.box_size);

            // Let the row logic (add-button state, summary) see the filled
            // description immediately.
            var view = input.ownerDocument && input.ownerDocument.defaultView
                ? input.ownerDocument.defaultView
                : window;
            input.dispatchEvent(new view.Event('input', { bubbles: true }));

            close();

            var quantity = row.querySelector('input[name$="[quantity]"]');
            if (quantity && !quantity.readOnly && !quantity.disabled) {
                quantity.focus();
            }
        }

        function fetchSuggestions(query, seq) {
            if (controller) {
                controller.abort();
            }
            controller = new AbortController();

            var separator = endpoint.indexOf('?') === -1 ? '?' : '&';

            fetch(endpoint + separator + 'q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Suggestion request failed');
                    }

                    return response.json();
                })
                .then(function (data) {
                    if (seq !== requestSeq) {
                        return;
                    }
                    if (!activeInput || activeInput.value.trim() !== query) {
                        return;
                    }

                    render(Array.isArray(data.items) ? data.items : []);
                })
                .catch(function () {
                    // Aborted or unavailable — an absent suggestion list must
                    // never block typing.
                });
        }

        function scheduleFetch(query, delay) {
            clearTimeout(debounceTimer);
            var seq = ++requestSeq;

            debounceTimer = setTimeout(function () {
                fetchSuggestions(query, seq);
            }, delay);
        }

        rowsContainer.querySelectorAll('input[name$="[description]"]').forEach(initInput);

        rowsContainer.addEventListener('focusin', function (event) {
            if (!isDescriptionInput(event.target) || event.target.readOnly || event.target.disabled) {
                return;
            }

            focusInput(event.target);
        });

        rowsContainer.addEventListener('input', function (event) {
            if (!isDescriptionInput(event.target)) {
                return;
            }

            focusInput(event.target);

            if (event.target.readOnly || event.target.disabled) {
                return;
            }

            var query = event.target.value.trim();

            if (query.length < MIN_CHARS) {
                close();
                return;
            }

            scheduleFetch(query, DEBOUNCE_MS);
        });

        rowsContainer.addEventListener('keydown', function (event) {
            if (!isDescriptionInput(event.target)) {
                return;
            }

            focusInput(event.target);

            var isOpen = !panel.classList.contains('hidden');

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                if (!isOpen) {
                    var query = event.target.value.trim();

                    if (query !== '') {
                        event.preventDefault();
                        scheduleFetch(query, 0);
                    }
                    return;
                }

                event.preventDefault();

                if (results.length === 0) {
                    return;
                }

                var step = event.key === 'ArrowDown' ? 1 : -1;
                setActive((activeIndex + step + results.length) % results.length);

                return;
            }

            if (event.key === 'Enter') {
                // Only a row the user explicitly highlighted with the arrow
                // keys is accepted. Plain Enter closes the list and is left
                // to submit the form — it must never overwrite what they typed.
                if (isOpen && activeIndex >= 0) {
                    event.preventDefault();
                    select(activeIndex);
                } else if (isOpen) {
                    close();
                }

                return;
            }

            if (event.key === 'Escape' && isOpen) {
                event.preventDefault();
                close();
            }
        });

        rowsContainer.addEventListener('focusout', function (event) {
            if (!isDescriptionInput(event.target)) {
                return;
            }

            var leaving = event.target;

            window.setTimeout(function () {
                if (document.activeElement === leaving) {
                    return;
                }
                if (panel.contains(document.activeElement)) {
                    return;
                }
                // Focus already moved to another description field (a freshly
                // added row, say) — that field's own search owns the panel now.
                if (activeInput !== leaving) {
                    return;
                }

                close();
            }, 0);
        });

        panel.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });

        panel.addEventListener('click', function (event) {
            var option = event.target && event.target.closest
                ? event.target.closest('[data-suggestion-index]')
                : null;

            if (!option) {
                return;
            }

            select(parseInt(option.getAttribute('data-suggestion-index'), 10));
        });

        document.addEventListener('pointerdown', function (event) {
            if (panel.classList.contains('hidden')) {
                return;
            }
            if (panel.contains(event.target) || event.target === activeInput) {
                return;
            }

            close();
        });

        document.addEventListener('scroll', positionPanel, true);
        window.addEventListener('resize', positionPanel);

        // Exposed for debugging and tests.
        window.ItemSuggest = {
            close: close,
            select: select,
            panel: panel,
        };
    })();
</script>
@endpush
