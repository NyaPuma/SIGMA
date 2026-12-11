/**
 * Ticket parts consumption.
 *
 * The browser only sends part ids and quantities: stock, unit price and
 * movement direction are decided by the server. Idempotency keys are kept per
 * operation signature until the server confirms it, so a retry after a network
 * error cannot consume the same parts twice.
 */

import { authHeader } from '../../utils/api.js';
import { escapeHtml } from '../../utils/escape.js';
import { formatCurrency } from '../../utils/locale.js';
import { state } from './state.js';

const translations = () => window.SGM_TICKET_DETAIL_I18N || {};

let selectedPart = null;
let searchTimer = null;

function t(key, fallback) {
    return translations()[key] || fallback;
}

function feedback(message, isError = false) {
    const element = document.getElementById('partsFeedback');
    if (!element) return;

    element.textContent = message;
    element.className = `text-xs font-medium ${isError ? 'text-danger' : 'text-success'}`;
}

function newKey() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();

    return `k-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

function idempotencyKey(signature) {
    const storageKey = `parts-op:${state.ticketId}:${signature}`;
    let key = window.sessionStorage.getItem(storageKey);

    if (!key) {
        key = newKey();
        window.sessionStorage.setItem(storageKey, key);
    }

    return { key, storageKey };
}

function clearIdempotencyKey(storageKey) {
    window.sessionStorage.removeItem(storageKey);
}

function renderParts(data) {
    const card = document.getElementById('partsCard');
    const list = document.getElementById('partsList');
    const total = document.getElementById('partsTotal');
    const controls = document.getElementById('partsCanHandle');
    const movements = document.getElementById('partsMovements');
    if (!card || !list || !total || !controls) return;

    const parts = Array.isArray(data.parts) ? data.parts : [];
    const canHandle = Boolean(data.can_handle);

    card.classList.toggle('hidden', !canHandle && parts.length === 0);
    controls.classList.toggle('hidden', !canHandle);
    total.textContent = formatCurrency(Number(data.total_cost) || 0);

    list.innerHTML = parts.length
        ? parts.map((part) => {
            const returnControls = canHandle && part.remaining_quantity > 0
                ? `<input type="number" min="1" max="${Number(part.remaining_quantity)}" value="${Number(part.remaining_quantity)}" class="parts-return-qty w-14 rounded-lg border border-(--border) bg-(--surface) px-1.5 py-1 text-xs font-mono text-(--text)" data-part-id="${Number(part.part_id)}" aria-label="${escapeHtml(t('quantity', 'Quantity'))}">
                   <button type="button" class="btn-return-part rounded-lg border border-(--border) px-2 py-1 text-xs font-bold text-(--text-soft) transition hover:text-(--text)" data-part-id="${Number(part.part_id)}">${escapeHtml(t('return', 'Return'))}</button>`
                : '';

            return `<div class="flex items-center justify-between gap-2 rounded-xl border border-(--border) bg-(--surface-2) px-2 py-1.5">
                <div class="min-w-0">
                    <p class="truncate text-xs font-bold text-(--text)">${escapeHtml(part.name)}</p>
                    <p class="text-[10px] text-(--text-soft)">${escapeHtml(part.sku)} · ${Number(part.consumed_quantity)} ${escapeHtml(part.unit_of_measure)}${Number(part.returned_quantity) > 0 ? ` · ${escapeHtml(t('returned', 'Returned'))} ${Number(part.returned_quantity)}` : ''}</p>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="font-mono text-xs font-bold text-(--text-soft)">${formatCurrency(Number(part.cost) || 0)}</span>
                    ${returnControls}
                </div>
            </div>`;
        }).join('')
        : `<p class="py-2 text-center text-xs italic text-(--text-muted)">${escapeHtml(t('noParts', 'No parts registered yet.'))}</p>`;

    if (movements) {
        const rows = Array.isArray(data.movements) ? data.movements : [];
        movements.innerHTML = rows.length
            ? rows.map((movement) => `<div class="flex items-center justify-between gap-2 text-[10px] text-(--text-soft)">
                    <span class="truncate">${escapeHtml(movement.part_name)} · ${escapeHtml(String(movement.movement_type))} ${Number(movement.quantity)}</span>
                    <span class="font-mono">${formatCurrency((Number(movement.quantity) || 0) * (Number(movement.unit_price_snapshot) || 0))}</span>
                </div>`).join('')
            : `<p class="text-[10px] italic text-(--text-muted)">${escapeHtml(t('noMovements', 'No movements recorded.'))}</p>`;
    }
}

export async function fetchParts() {
    if (!state.ticketId) return;

    const card = document.getElementById('partsCard');
    if (!card) return;

    try {
        const response = await fetch(`/tickets/${state.ticketId}/parts`, { headers: authHeader() });
        if (!response.ok) return;

        renderParts(await response.json());
    } catch (e) {
        feedback(t('loadError', 'Unable to load the data at the moment.'), true);
    }
}

async function searchParts(query) {
    const results = document.getElementById('partSearchResults');
    if (!results) return;

    try {
        const response = await fetch(`/tickets/${state.ticketId}/parts/catalog?q=${encodeURIComponent(query)}`, { headers: authHeader() });
        if (!response.ok) {
            results.innerHTML = '';
            return;
        }

        const data = await response.json();
        const parts = Array.isArray(data.parts) ? data.parts : (data.parts?.data || []);

        results.innerHTML = parts.length
            ? parts.map((part) => `<button type="button" class="part-option flex w-full items-center justify-between gap-2 rounded-lg border border-(--border) bg-(--surface-2) px-2 py-1.5 text-left text-xs transition hover:border-primary/40" data-part-id="${Number(part.id)}" data-part-name="${escapeHtml(part.name)}" data-part-sku="${escapeHtml(part.sku)}" data-part-stock="${Number(part.current_stock)}">
                    <span class="min-w-0 truncate font-semibold text-(--text)">${escapeHtml(part.name)}</span>
                    <span class="shrink-0 text-[10px] text-(--text-soft)">${escapeHtml(part.sku)} · ${Number(part.current_stock)} ${escapeHtml(part.unit_of_measure || '')}</span>
                </button>`).join('')
            : `<p class="text-[10px] italic text-(--text-muted)">${escapeHtml(t('noResults', 'No results'))}</p>`;
    } catch (e) {
        results.innerHTML = '';
    }
}

async function postParts(url, payload, signature) {
    const { key, storageKey } = idempotencyKey(signature);

    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: { ...authHeader(), 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...payload, idempotency_key: key }),
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            const message = data.message
                || Object.values(data.errors || {})?.flat()?.[0]
                || t('saveError', 'Unable to save the data at the moment.');
            feedback(message, true);
            return false;
        }

        clearIdempotencyKey(storageKey);
        renderParts(data);
        feedback(data.message || t('partsSaved', 'Stock movement registered successfully.'));

        return true;
    } catch (e) {
        // Keep the key: the retry must replay the same operation.
        feedback(t('networkError', 'No connection to the server.'), true);
        return false;
    }
}

async function consumeSelectedPart() {
    if (!selectedPart) return;

    const quantityInput = document.getElementById('partQuantity');
    const quantity = Number(quantityInput?.value);

    if (!Number.isInteger(quantity) || quantity <= 0) {
        feedback(t('invalidQuantity', 'The quantity must be a positive integer.'), true);
        return;
    }

    const items = [{ part_id: selectedPart.id, quantity }];
    const signature = `consume:${items.map((item) => `${item.part_id}x${item.quantity}`).join(',')}`;

    const ok = await postParts(`/tickets/${state.ticketId}/parts/consume`, { items }, signature);

    if (ok) {
        selectedPart = null;
        const button = document.getElementById('btnAddPart');
        if (button) button.disabled = true;
        const results = document.getElementById('partSearchResults');
        if (results) results.innerHTML = '';
    }
}

async function returnPart(partId) {
    const input = document.querySelector(`.parts-return-qty[data-part-id="${partId}"]`);
    const quantity = Number(input?.value);

    if (!Number.isInteger(quantity) || quantity <= 0) {
        feedback(t('invalidQuantity', 'The quantity must be a positive integer.'), true);
        return;
    }

    await postParts(`/tickets/${state.ticketId}/parts/return`, { part_id: partId, quantity }, `return:${partId}x${quantity}`);
}

export function initParts() {
    const search = document.getElementById('partSearch');

    search?.addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => searchParts(search.value.trim()), 300);
    });

    document.getElementById('partSearchResults')?.addEventListener('click', (event) => {
        const option = event.target.closest('.part-option');
        if (!option) return;

        selectedPart = {
            id: Number(option.dataset.partId),
            name: option.dataset.partName,
            sku: option.dataset.partSku,
            stock: Number(option.dataset.partStock),
        };

        const button = document.getElementById('btnAddPart');
        if (button) button.disabled = false;
    });

    document.getElementById('btnAddPart')?.addEventListener('click', () => consumeSelectedPart());

    document.getElementById('partsList')?.addEventListener('click', (event) => {
        const button = event.target.closest('.btn-return-part');
        if (button?.dataset.partId) {
            returnPart(Number(button.dataset.partId));
        }
    });

    fetchParts();
}
