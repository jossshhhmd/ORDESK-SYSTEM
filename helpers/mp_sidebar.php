<?php
/* Manpower Planning Manager menu (John 2026-12-24, mockup "A revised"). Regroups the menu HTML sidebar.php already built,
   so hrefs, permission gates, active states and live badges stay as they are. Any error returns the menu untouched. */

if (!function_exists("mp_sidebar_regroup")) {
    /** Which bucket a menu entry belongs to, from its first link. */
    function mp_sidebar_bucket(string $href): string {
        foreach ([
            "~^dashboard\.php~" => "home", "~^my_calendar\.php~" => "mycal",
            "~^(log|ceo)_approvals\.php~" => "approval", "~^(admin_tickets|adl_branch_setup)\.php~" => "tickets",
            "~^audit_calendar\.php.*workspace=transpo~" => "audit_link", "~^audit_calendar\.php~" => "cal_audit",
            "~^admin_calendar\.php~" => "cal_admin", "~^(mis_calendar|telecom_expenses)\.php~" => "cal_mis",
            "~^(audit_dashboard|charges_monitoring)\.php~" => "charges", "~^adjustment_report\.php~" => "adjust",
            "~^audit\.php\?mode=~" => "audit_link", "~^(monthly_supplies|inventory)\.php~" => "supplies",
            "~^system_support\.php|^support_calendar\.php~" => "support", "~^accounting_~" => "drop",
        ] as $pattern => $bucket) if (preg_match($pattern, $href)) return $bucket;
        return "rest";
    }

    function mp_sidebar_text(DOMElement $el): string {
        $x = new DOMXPath($el->ownerDocument);
        $label = $x->query(".//*[contains(concat(' ',@class,' '),' nav-text ')]", $el)->item(0);
        if ($label) return trim($label->textContent);
        $text = "";
        foreach ($el->childNodes as $n) if ($n instanceof DOMText) $text .= $n->textContent;
        return trim($text);
    }

    /** A plain submenu link: same attributes and badge, no icon. */
    function mp_sidebar_link(DOMElement $a): string {
        $doc = $a->ownerDocument;
        $copy = $a->cloneNode(false);
        $copy->appendChild($doc->createTextNode(mp_sidebar_text($a)));
        foreach ($a->childNodes as $n) if ($n instanceof DOMElement && preg_match("~\bnav-badge\b~", $n->getAttribute("class"))) $copy->appendChild($n->cloneNode(true));
        return $doc->saveHTML($copy);
    }

    function mp_sidebar_links(array $entries): string {
        $html = "";
        foreach ($entries as $entry) foreach ($entry["links"] as $a) $html .= mp_sidebar_link($a);
        return $html;
    }

    function mp_sidebar_group(string $icon, string $label, string $body, bool $open): string {
        return '<details class="side-dropdown mp-group" name="mpsb"' . ($open ? " open" : "") . '><summary><span class="nav-left">' . sb_icon($icon)
            . '<span class="nav-text">' . htmlspecialchars($label) . '</span></span><span class="nav-badge mp-total" hidden></span><span class="chev"></span></summary><div class="side-submenu">' . $body . "</div></details>";
    }

    /** A dropdown that sits inside a group (Audit Calendar, Charges Report, ...). One link stays a plain link. */
    function mp_sidebar_row(array $entry): string {
        if (!$entry["dropdown"]) return mp_sidebar_link($entry["links"][0]);
        $open = mp_sidebar_is_active([$entry]);
        return '<details class="side-dropdown mp-row" name="mpsb-row"' . ($open ? " open" : "") . '><summary><span class="mp-row-label">'
            . htmlspecialchars($entry["label"]) . '</span><span class="chev"></span></summary><div class="side-submenu">' . mp_sidebar_links([$entry]) . "</div></details>";
    }

    function mp_sidebar_is_active(array $entries): bool {
        foreach ($entries as $entry) foreach ($entry["links"] as $a) if (preg_match("~\bactive\b~", $a->getAttribute("class"))) return true;
        return false;
    }

    function mp_sidebar_regroup(string $html): string {
        try {
            $doc = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $doc->loadHTML('<?xml encoding="utf-8" ?><div id="mproot">' . $html . "</div>");
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $root = $doc->getElementById("mproot");
            if (!$root) return $html;
            $b = [];
            foreach ($root->childNodes as $node) {
                if (!($node instanceof DOMElement)) continue;
                $links = $node->tagName === "a" ? [$node] : iterator_to_array($node->getElementsByTagName("a"));
                $key = $links ? mp_sidebar_bucket($links[0]->getAttribute("href")) : "rest";
                $label = "";
                if ($node->tagName === "details") {
                    $summary = $node->getElementsByTagName("summary")->item(0);
                    $label = $summary ? mp_sidebar_text($summary) : "";
                    $node->setAttribute("name", "mpsb");
                }
                $b[$key][] = ["node" => $node, "links" => $links, "label" => $label, "dropdown" => $node->tagName === "details"];
            }
            // Not the menu we expect: leave it alone.
            if (empty($b["home"]) || (empty($b["cal_audit"]) && empty($b["charges"]))) return $html;

            $raw = function (string $key) use (&$b, $doc) {
                $out = "";
                foreach ($b[$key] ?? [] as $entry) $out .= $doc->saveHTML($entry["node"]);
                return $out;
            };
            $out = $raw("home") . $raw("mycal");

            $body = mp_sidebar_links($b["approval"] ?? []);
            foreach ($b["tickets"] ?? [] as $entry) {
                if ($entry["dropdown"]) $body .= '<div class="side-submenu-group">' . htmlspecialchars($entry["label"]) . "</div>";
                $body .= mp_sidebar_links([$entry]);
            }
            $approvals = array_merge($b["approval"] ?? [], $b["tickets"] ?? []);
            if ($approvals) $out .= mp_sidebar_group("approval", "Approvals & Tickets", $body, mp_sidebar_is_active($approvals));

            $audit = "";
            foreach (["cal_audit", "charges", "adjust", "audit_link"] as $key) foreach ($b[$key] ?? [] as $entry) $audit .= mp_sidebar_row($entry);
            $panes = ["Audit" => [$audit, ["cal_audit", "charges", "adjust", "audit_link"]], "Admin" => [mp_sidebar_links($b["cal_admin"] ?? []), ["cal_admin"]], "MIS" => [mp_sidebar_links($b["cal_mis"] ?? []), ["cal_mis"]]];
            $panes = array_filter($panes, function ($pane) { return $pane[0] !== ""; });
            $selected = (string)array_key_first($panes);
            $anyActive = false;
            foreach ($panes as $name => $pane) foreach ($pane[1] as $key) if (mp_sidebar_is_active($b[$key] ?? [])) { $selected = $name; $anyActive = true; }
            $tabs = '<div class="mp-tabs" role="tablist" aria-label="Team">';
            $bodies = "";
            foreach ($panes as $name => $pane) {
                $on = $name === $selected;
                $tabs .= '<button type="button" role="tab" data-mp-tab="' . $name . '" aria-selected="' . ($on ? "true" : "false") . '">' . $name . '<span class="mp-count" hidden></span></button>';
                $bodies .= '<div class="mp-pane" role="tabpanel" data-mp-pane="' . $name . '"' . ($on ? "" : " hidden") . ">" . $pane[0] . "</div>";
            }
            $out .= mp_sidebar_group("calendar", "Calendars & Reports", $tabs . "</div>" . $bodies, $anyActive);

            $supplies = "";
            foreach ($b["supplies"] ?? [] as $entry) $supplies .= mp_sidebar_row($entry);
            $out .= $raw("rest") . ($supplies !== "" ? mp_sidebar_group("inventory", "Supplies", $supplies, mp_sidebar_is_active($b["supplies"])) : "") . $raw("support");
            return $out . mp_sidebar_assets();
        } catch (Throwable $e) {
            error_log("mp_sidebar: " . $e->getMessage());
            return $html;
        }
    }

    function mp_sidebar_assets(): string {
        return <<<'HTML'
<!-- patch-v2.1089 -->
<style>
.sidebar.mp-menu .profile-card{display:flex!important;flex-direction:row!important;align-items:center!important;text-align:left!important;gap:8px!important;padding:8px 0 10px!important;margin:0 0 6px!important;min-height:0!important;background:none!important;border:0!important;border-bottom:1px solid #edf1f6!important;border-radius:0!important;box-shadow:none!important;flex:none}
.sidebar.mp-menu .profile-card>div:not(.avatar):not(.profile-actions){min-width:0;flex:1}
.sidebar.mp-menu .profile-card .avatar{width:40px!important;height:40px!important;flex:0 0 40px!important;margin:0!important}
.sidebar.mp-menu .profile-card .profile-name{font-size:13px!important;line-height:1.3!important;margin:0!important;white-space:normal!important;overflow-wrap:anywhere}
.sidebar.mp-menu .profile-card .profile-role{font-size:11px!important;margin:2px 0 0!important}
.sidebar.mp-menu .profile-card .profile-actions{display:block!important;margin:0!important;padding:0!important;border:0!important;width:auto!important}
.sidebar.mp-menu .profile-card .profile-actions a{display:block;white-space:nowrap;font-size:10.5px!important;font-weight:700;color:#244a95!important;background:#fff!important;border:1px solid #cbd8ee!important;border-radius:8px;padding:7px 6px!important;min-height:0!important;margin:0!important;text-decoration:none}
.sidebar.mp-menu>a,.sidebar.mp-menu>.side-dropdown,.sidebar.mp-menu>.side-added{flex-shrink:0}
.sidebar.mp-menu>a,.sidebar.mp-menu>.side-dropdown{margin-bottom:2px!important}
.sidebar.ordesk-admin-sidebar.mp-menu>a,.sidebar.ordesk-admin-sidebar.mp-menu>.side-dropdown>summary{min-height:38px!important;margin-bottom:0!important}
.sidebar.mp-menu .chev{font-size:0!important;transform:none!important}
.sidebar.mp-menu .chev::before{content:"\25BC";font-size:10px}
.sidebar.mp-menu details[open]>summary .chev{transform:none!important}
.sidebar.mp-menu details[open]>summary .chev::before{content:"\25B2"}
.sidebar.mp-menu .mp-group>summary .mp-total{margin-left:auto;margin-right:8px}
.sidebar.mp-menu .mp-group>summary .mp-total[hidden],.sidebar.mp-menu .mp-group[open]>summary .mp-total{display:none!important}
.sidebar.mp-menu .mp-group>.side-submenu{padding:3px 0 5px!important}
.sidebar.mp-menu .mp-group>.side-submenu a,.sidebar.mp-menu .mp-group>.side-submenu .side-submenu-group{padding-left:36px!important}
.sidebar.mp-menu .mp-group>.side-submenu a{display:flex;align-items:center;justify-content:space-between}
.sidebar.mp-menu .mp-tabs{display:flex;gap:3px;padding:3px;margin:0 0 3px;background:#eef2f8;border-radius:10px}
.sidebar.mp-menu .mp-tabs button{flex:1;min-width:0;height:32px;display:flex!important;align-items:center;justify-content:center;gap:5px;border:0;border-radius:8px;background:transparent;color:#4d5b70;font:inherit;font-size:12px;font-weight:700;cursor:pointer;padding:0}
.sidebar.mp-menu .mp-tabs button[aria-selected="true"]{background:#fff;color:#0f4fa8;box-shadow:0 1px 3px rgba(20,40,80,.14)}
.sidebar.mp-menu .mp-count{font-size:10px;background:#eaf3ff;color:#155dbd;border-radius:8px;padding:1px 5px}
.sidebar.mp-menu .mp-count[hidden],.sidebar.mp-menu .mp-pane[hidden]{display:none!important}
.sidebar.mp-menu .mp-row{margin:0!important}
.sidebar.mp-menu .mp-row>summary{display:flex!important;align-items:center;justify-content:space-between;gap:8px;min-height:31px!important;padding:0 9px 0 14px!important;border:0!important;border-radius:8px;background:transparent!important;color:#3f4e66!important;font-size:12.5px!important;font-weight:700!important;box-shadow:none!important;cursor:pointer;list-style:none}
.sidebar.mp-menu .mp-row[open]>summary{background:#f2f6fb!important;color:#154f9e!important}
.sidebar.mp-menu .mp-row>summary .nav-badge{margin-left:auto}
.sidebar.mp-menu .mp-row>.side-submenu{padding:0!important}
.sidebar.mp-menu .mp-group .mp-row>.side-submenu a{padding-left:30px!important;min-height:28px!important}
.sidebar.mp-menu .mp-pane{display:flex;flex-direction:column;gap:1px}
.sidebar.mp-menu .mp-group>.side-submenu .mp-pane>a{min-height:31px!important}
.sidebar.mp-menu .mp-group>.side-submenu .mp-pane[data-mp-pane="Audit"]>a{padding-left:14px!important}
.sidebar.mp-menu .sidebar-footer{position:sticky;bottom:-16px;z-index:2;background:#fff;padding-bottom:16px!important;margin-bottom:-16px;flex:none}
.sidebar.mp-menu .mp-row>summary{margin:0!important}
.sidebar.mp-menu .mp-row>summary .chev{order:2}
.sidebar.ordesk-admin-sidebar.mp-menu>.side-dropdown[open]>summary .chev{color:#fff!important}
@media (min-width:761px){
html:not(.ordesk-sidebar-collapsed) .sidebar.ordesk-admin-sidebar.mp-menu>a,html:not(.ordesk-sidebar-collapsed) .sidebar.ordesk-admin-sidebar.mp-menu>.side-dropdown>summary{padding:7px 10px!important}
html.ordesk-sidebar-collapsed .sidebar.mp-menu .profile-card{justify-content:center}
html.ordesk-sidebar-collapsed .sidebar.mp-menu .profile-card>:not(.avatar){display:none!important}
html.ordesk-sidebar-collapsed .sidebar.mp-menu .mp-group>summary{position:relative}
html.ordesk-sidebar-collapsed .sidebar.mp-menu .mp-group>summary .mp-total:not([hidden]){display:inline-flex!important;align-items:center;justify-content:center;position:absolute!important;top:2px!important;right:6px!important;margin:0!important;background:#c02f3a!important;color:#fff!important;border-color:#c02f3a!important}
}
</style>
<script>
document.addEventListener("DOMContentLoaded", function () {
    var nav = document.querySelector(".sidebar.mp-menu");
    if (!nav) return;
    var sum = function (box) { var n = 0; box.querySelectorAll("a > .nav-badge").forEach(function (b) { n += parseInt(b.textContent, 10) || 0; }); return n; };
    var show = function (el, n) {
        if (!el) return;
        var text = n > 0 ? String(n) : "";
        if (el.textContent !== text) el.textContent = text;
        if (el.hidden !== !n) el.hidden = !n;
    };
    var totals = function () {
        nav.querySelectorAll(".mp-group").forEach(function (g) { show(g.querySelector(":scope > summary .mp-total"), sum(g)); });
        nav.querySelectorAll("[data-mp-tab]").forEach(function (t) { show(t.querySelector(".mp-count"), sum(nav.querySelector('[data-mp-pane="' + t.dataset.mpTab + '"]'))); });
    };
    nav.addEventListener("click", function (event) {
        var tab = event.target.closest("[data-mp-tab]");
        if (tab) {
            nav.querySelectorAll("[data-mp-tab]").forEach(function (t) { t.setAttribute("aria-selected", t === tab ? "true" : "false"); });
            nav.querySelectorAll("[data-mp-pane]").forEach(function (p) { p.hidden = p.dataset.mpPane !== tab.dataset.mpTab; });
        }
        // Collapsed rail: a group click expands the sidebar with that group open.
        var summary = event.target.closest("summary");
        if (summary && document.documentElement.classList.contains("ordesk-sidebar-collapsed")) {
            var toggle = document.getElementById("ordeskSidebarToggle");
            if (toggle) { event.preventDefault(); toggle.click(); summary.parentElement.open = true; }
        }
    });
    new MutationObserver(totals).observe(nav, { childList: true, subtree: true, characterData: true });
    totals();
});
</script>
HTML;
    }
}
