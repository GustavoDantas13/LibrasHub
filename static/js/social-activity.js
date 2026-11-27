(() => {
    'use strict';

    const root = document.querySelector('[data-social-activity-api]');
    if (!root || window.LibrasHubActivity) return;
    const api = root.dataset.socialActivityApi;
    let state = {chats: {}, communities: {}, totals: {}};
    let requestId = 0;
    let unavailable = false;

    function paintBadge(badge, count) {
        const total = Number(count) || 0;
        badge.hidden = total === 0;
        badge.querySelector('[aria-hidden]').textContent = total > 99 ? '99+' : String(total);
        badge.querySelector('.activity-count-label').textContent = total ? `${total} não lida(s)` : '';
    }

    function refreshBadges() {
        document.querySelectorAll('[data-activity-total]').forEach(badge => {
            paintBadge(badge, state.totals[badge.dataset.activityTotal]);
        });
        document.querySelectorAll('[data-activity-group]').forEach(badge => {
            paintBadge(badge, state[badge.dataset.activityGroup]?.[badge.dataset.activityId]);
        });
    }

    async function refresh() {
        if (document.hidden || unavailable) return;
        const revision = ++requestId;
        try {
            const response = await fetch(`${api}?action=activity`, {cache: 'no-store'});
            if (response.status === 401) unavailable = true;
            if (!response.ok) return;
            const result = await response.json();
            if (!result.ok || revision !== requestId) return;
            state = result;
            refreshBadges();
        } catch {
            // Mantém a última leitura dos contadores até a próxima atualização.
        }
    }

    async function mark(action, data, csrf) {
        const response = await fetch(`${api}?${new URLSearchParams({action})}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({csrf, ...data})
        });
        if (!response.ok) return false;
        // Ignora uma leitura de contadores iniciada antes da alteração.
        requestId++;
        await refresh();
        return true;
    }

    window.LibrasHubActivity = {
        refreshBadges,
        mark,
        total: key => Number(state.totals[key]) || 0,
        badge: (group, id) => `<span class="activity-count" data-activity-group="${group}" data-activity-id="${Number(id)}" hidden><span aria-hidden="true"></span><span class="activity-count-label"></span></span>`
    };

    document.addEventListener('visibilitychange', refresh);
    document.addEventListener('DOMContentLoaded', refresh, {once:true});
    setInterval(refresh, 20000);
})();
