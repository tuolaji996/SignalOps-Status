// SignalOps-Status core behaviour (loaded on every page as an ES module): theme switcher,
// top-bar clock and expandable table rows. Hand-maintained plain JS, no build step.

// ---- Theme ----------------------------------------------------------------------------------
// Cycles system -> light -> dark without a reload. The link still works without JS
// (?theme=... sets the cookie server-side and redirects back). The server writes
// <html data-theme="light|dark"> (omitted for "system") and data-theme-pref="system|light|dark".
// The cookie name defaults to "signalops_theme" (matches the server's Preferences::THEME_COOKIE) and can be
// overridden with <html data-theme-cookie="...">.
const THEME_ORDER = ["system", "light", "dark"];
const DEFAULT_THEME_COOKIE = "signalops_theme";

function themeCookieName() {
  return document.documentElement.dataset.themeCookie || DEFAULT_THEME_COOKIE;
}

export function setTheme(theme) {
  const root = document.documentElement;
  root.dataset.themePref = theme;
  if (theme === "system") {
    delete root.dataset.theme;
  } else {
    root.dataset.theme = theme;
  }
  const meta = document.querySelector('meta[name="color-scheme"]');
  if (meta) meta.content = theme === "system" ? "dark light" : theme;
  const secure = location.protocol === "https:" ? "; Secure" : "";
  document.cookie = `${themeCookieName()}=${theme}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;
}

export function initTheme() {
  document.querySelectorAll("[data-theme-toggle]").forEach((link) => {
    link.addEventListener("click", (event) => {
      event.preventDefault();
      const pref = document.documentElement.dataset.themePref;
      const current = THEME_ORDER.includes(pref) ? pref : "system";
      const next = THEME_ORDER[(THEME_ORDER.indexOf(current) + 1) % THEME_ORDER.length];
      setTheme(next);
      // data-label-system / data-label-light / data-label-dark
      const label = link.dataset[`label${next[0].toUpperCase()}${next.slice(1)}`];
      if (label) link.textContent = label;
      if (link.href) {
        const url = new URL(link.href, location.href);
        url.searchParams.set("theme", THEME_ORDER[(THEME_ORDER.indexOf(next) + 1) % THEME_ORDER.length]);
        link.href = url.pathname + url.search;
      }
    });
  });
}

// ---- Clock ----------------------------------------------------------------------------------
// Ticks the top-bar clock once a second. Time zone: data-clock-tz on the [data-clock] element,
// else <html data-timezone>, else America/Toronto.
export function initClock() {
  const date = document.querySelector("[data-clock-date]");
  const time = document.querySelector("[data-clock-time]");
  if (!date || !time) return;
  const holder = document.querySelector("[data-clock]");
  const timeZone = (holder && holder.dataset.clockTz) || document.documentElement.dataset.timezone || "America/Toronto";
  const options = {
    year: "numeric", month: "2-digit", day: "2-digit",
    hour: "2-digit", minute: "2-digit", second: "2-digit",
    hour12: false, timeZoneName: "short",
  };
  let fmt;
  try {
    fmt = new Intl.DateTimeFormat("en-CA", { ...options, timeZone });
  } catch {
    fmt = new Intl.DateTimeFormat("en-CA", options);
  }
  const tick = () => {
    const p = Object.fromEntries(fmt.formatToParts(new Date()).map((part) => [part.type, part.value]));
    date.textContent = `${p.year}-${p.month}-${p.day}`;
    time.textContent = `${p.hour === "24" ? "00" : p.hour}:${p.minute}:${p.second} ${p.timeZoneName}`;
  };
  tick();
  window.setInterval(tick, 1000);
}

// ---- Tables ---------------------------------------------------------------------------------
// Expandable table rows (rows with a detail row). Click anywhere on the row or use the toggle
// button (keyboard accessible).
export function initTables(root) {
  root.querySelectorAll("tr.ui-row-expandable").forEach((row) => {
    if (row.dataset.bound) return;
    row.dataset.bound = "1";
    const button = row.querySelector(".ui-row-toggle");
    if (!button) return;
    const toggle = () => {
      const detail = document.getElementById(button.getAttribute("aria-controls") || "");
      if (!detail) return;
      const open = button.getAttribute("aria-expanded") !== "true";
      button.setAttribute("aria-expanded", String(open));
      detail.hidden = !open;
      if (row.parentElement) row.parentElement.classList.toggle("is-open", open);
    };
    button.addEventListener("click", (event) => {
      event.stopPropagation();
      toggle();
    });
    row.addEventListener("click", (event) => {
      const target = event.target;
      if (target instanceof Element && target.closest("a, button, input, select, textarea")) return;
      const selection = window.getSelection();
      if (selection && selection.toString()) return;
      toggle();
    });
  });
}

initTheme();
initClock();
initTables(document);

// The index lives entirely in the sidebar. Never send search terms to the server.
const aliases = {
    "/servers": "伺服器", "/logs": "日誌", "/overview": "總覽", "/latency": "延遲", "/alerts": "警報",
    "/ops/tunnels": "cloudflare tailscale tunnel status 隧道狀態 隧道状态 網路中心 網絡中心 事件中心 拓撲 topology uptime",
};
const groupAliases = { home: "監控", ops: "運維" };
const normalize = (value) => value.normalize("NFKC").toLowerCase().trim();
// Start hidden to avoid flashing NEW on every navigation. Use stable nav keys across locales.
function initNewBadges(nav) {
    const badges = document.querySelectorAll("[data-new-for]");
    const current = nav.querySelector("[data-viewed] [data-new-for]")?.dataset.newFor;
    const prefix = "signalops.nav.seen.";
    const sync = () => {
        for (const badge of badges) {
            const key = badge.dataset.newFor;
            if (!key || key === current)
                continue;
            try {
                badge.hidden = localStorage.getItem(prefix + key) === "1";
            }
            catch { /* Leave hidden if the browser blocks storage. */ }
        }
    };
    if (current) {
        try {
            localStorage.setItem(prefix + current, "1");
        }
        catch { /* Storage is optional. */ }
    }
    sync();
    window.addEventListener("storage", event => {
        if (!event.key || event.key.startsWith(prefix))
            sync();
    });
    window.addEventListener("pageshow", event => { if (event.persisted)
        sync(); });
}
function initSidebar() {
    const nav = document.querySelector(".app-nav");
    if (!nav)
        return;
    initNewBadges(nav);
    const toggle = nav.querySelector(".nav-search-toggle");
    const search = nav.querySelector("#nav-search");
    const input = search?.querySelector("input");
    const empty = search?.querySelector(".nav-empty");
    if (!toggle || !input || !search || !empty)
        return;
    let filtering = false;
    const groups = [...nav.querySelectorAll("details.nav-group")].map(group => {
        const area = group.dataset.area ?? "";
        const key = "signalops.nav.closed." + area;
        const summary = group.querySelector("summary");
        const label = [summary.textContent, summary.dataset.alt, groupAliases[area]].join(" ");
        const items = [...group.querySelectorAll(".nav-item")].map(link => ({
            link,
            text: normalize([label, link.firstElementChild?.textContent, link.dataset.alt,
                link.pathname, aliases[link.pathname]].join(" ")),
        }));
        try {
            group.open = localStorage.getItem(key) !== "1";
        }
        catch { /* Storage is optional. */ }
        const record = { group, items, expanded: group.open };
        // Native toggle is queued asynchronously and can be lost on immediate navigation.
        summary.addEventListener("click", event => {
            event.preventDefault();
            group.open = !group.open;
            if (filtering)
                return;
            record.expanded = group.open;
            try {
                if (group.open)
                    localStorage.removeItem(key);
                else
                    localStorage.setItem(key, "1");
            }
            catch { /* Keep the preference for this page only. */ }
        });
        return record;
    });
    const filter = () => {
        const terms = normalize(input.value).split(/\s+/).filter(Boolean);
        filtering = terms.length > 0;
        let count = 0;
        for (const { group, items, expanded } of groups) {
            let matches = 0;
            for (const { link, text } of items) {
                link.hidden = !terms.every(term => text.includes(term));
                if (!link.hidden)
                    matches++;
            }
            group.hidden = matches === 0;
            group.open = filtering ? matches > 0 : expanded;
            count += matches;
        }
        empty.hidden = count > 0;
        nav.scrollTop = 0;
    };
    const setOpen = (open) => {
        search.hidden = !open;
        toggle.setAttribute("aria-expanded", String(open));
        const label = (open ? toggle.dataset.closeLabel : toggle.dataset.openLabel) ?? "";
        toggle.title = label;
        toggle.setAttribute("aria-label", label);
        if (open) {
            nav.scrollTop = 0;
            input.focus();
        }
        else {
            input.value = "";
            filter();
            toggle.focus();
        }
    };
    toggle.hidden = false;
    toggle.title = toggle.dataset.openLabel ?? "";
    toggle.addEventListener("click", () => setOpen(search.hidden));
    input.addEventListener("input", filter);
    nav.addEventListener("keydown", event => {
        if (event.isComposing || search.hidden)
            return;
        if (event.key === "Escape") {
            event.preventDefault();
            setOpen(false);
        }
        else if (event.key === "Enter" && event.target === input && filtering) {
            event.preventDefault();
            nav.querySelector("details[open] .nav-item:not([hidden])")?.click();
        }
    });
    if (input.value) {
        setOpen(true);
        filter();
    }
}

// Preserve the hash-link fallback and keep the page's scroll position when closing More.
function initPhone() {
    const settings = document.querySelector(".phone-settings");
    const metrics = document.querySelector(".phone-metrics");
    for (const button of [settings, metrics]) {
        if (!button)
            continue;
        button.hidden = false;
        button.addEventListener("click", () => {
            const expanded = button.getAttribute("aria-expanded") === "true";
            button.setAttribute("aria-expanded", String(!expanded));
            if (button === metrics)
                button.closest("section")?.scrollIntoView({ block: "nearest" });
        });
    }
    const mobile = matchMedia("(max-width: 760px)");
    const nav = document.querySelector("#nav");
    const main = document.querySelector(".app-main");
    const more = document.querySelector('.mobile-tab[href="#nav"]');
    const close = nav?.querySelector(".app-nav-close");
    if (!nav || !main || !more || !close)
        return;
    const syncMenu = () => {
        const open = mobile.matches && location.hash === "#nav";
        main.inert = open;
        more.setAttribute("aria-expanded", String(open));
        if (open)
            close.focus({ preventScroll: true });
    };
    const dismiss = () => {
        if (history.state?.phoneMenu)
            history.back();
        else {
            location.replace("#main");
        }
        more.focus({ preventScroll: true });
    };
    more.addEventListener("click", event => {
        if (!mobile.matches || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)
            return;
        if (location.hash === "#nav") {
            event.preventDefault();
            dismiss();
        }
        else {
            // Native navigation updates :target. Tag the entry so Back restores the prior anchor.
            window.addEventListener("hashchange", () => {
                if (location.hash === "#nav")
                    history.replaceState({ phoneMenu: true }, "");
            }, { once: true });
        }
    });
    close.addEventListener("click", event => { event.preventDefault(); dismiss(); });
    document.addEventListener("keydown", event => {
        if (event.key !== "Escape" || event.defaultPrevented || !mobile.matches)
            return;
        if (location.hash === "#nav")
            dismiss();
        else if (settings?.getAttribute("aria-expanded") === "true") {
            settings.click();
            settings.focus();
        }
    });
    window.addEventListener("hashchange", syncMenu);
    window.addEventListener("pageshow", syncMenu);
    mobile.addEventListener("change", syncMenu);
    syncMenu();
}

initSidebar();
initPhone();
