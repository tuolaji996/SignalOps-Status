function initTunnels(initial) {
    let panel = initial;
    let pending;
    let lastUpdate = Date.now();
    async function load(url, navigate = false, showDetails = false) {
        if (!navigate && pending)
            return;
        pending?.abort();
        const request = new AbortController();
        pending = request;
        const timeout = window.setTimeout(() => request.abort(), 12000);
        try {
            const endpoint = new URL(url);
            endpoint.searchParams.set("panel", "1");
            const response = await fetch(endpoint, { cache: "no-store", signal: request.signal });
            if (response.status === 401) {
                window.location.reload();
                return;
            }
            if (!response.ok)
                throw new Error("No panel");
            const next = new DOMParser().parseFromString(await response.text(), "text/html")
                .querySelector("[data-tunnels]");
            if (request !== pending)
                return;
            if (!next)
                throw new Error("Invalid panel");
            const focused = document.activeElement?.closest("[data-tn-nav]")?.dataset.tnNav;
            panel.replaceWith(next);
            panel = next;
            lastUpdate = Date.now();
            if (navigate && location.href !== url.href)
                history.replaceState(null, "", url);
            if (focused) {
                [...panel.querySelectorAll("[data-tn-nav]")]
                    .find(el => el.dataset.tnNav === focused)?.focus({ preventScroll: true });
            }
            if (showDetails)
                panel.querySelector(".tn-details")?.scrollIntoView({ block: "start" });
            else if (navigate && panel.getBoundingClientRect().top < 0)
                panel.scrollIntoView({ block: "start" });
        }
        catch {
            if (request === pending) {
                panel.querySelector(".tn-refresh-error")?.removeAttribute("hidden");
                panel.classList.add("tn-disconnected");
            }
        }
        finally {
            window.clearTimeout(timeout);
            if (request === pending)
                pending = undefined;
        }
    }
    document.addEventListener("click", event => {
        if (!(event.target instanceof Element) || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey)
            return;
        const link = event.target.closest("a[data-tn-nav]");
        if (!link || !panel.contains(link))
            return;
        event.preventDefault();
        void load(new URL(link.href), true, link.matches(".tn-row, .nc-map a, .nc-event, .nc-hour-row"));
    });
    function refresh() {
        if (!document.hidden && Date.now() - lastUpdate >= 30000)
            void load(new URL(location.href));
    }
    document.addEventListener("visibilitychange", refresh);
    window.setInterval(refresh, 30000);
}

const panel = document.querySelector("[data-tunnels]");
if (panel) initTunnels(panel);
