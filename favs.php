<script>window.parent.prependPath="./";</script>
<?php
$prependPath="./";

$globalShortcuts = array(
    "heading" => "",
    "position" => "append",
    "shortcuts" => array(),
);
$globalShortcutsFile = __DIR__ . "/config/global-shortcuts.json";
if (is_readable($globalShortcutsFile)) {
    $decodedShortcuts = json_decode(file_get_contents($globalShortcutsFile), true);
    if (is_array($decodedShortcuts)) {
        $shortcutCount = count($decodedShortcuts);
        $isList = $shortcutCount === 0 || array_keys($decodedShortcuts) === range(0, $shortcutCount - 1);
        if ($isList) {
            $globalShortcuts["shortcuts"] = $decodedShortcuts;
        } else {
            if (isset($decodedShortcuts["heading"]) && is_string($decodedShortcuts["heading"])) {
                $globalShortcuts["heading"] = trim($decodedShortcuts["heading"]);
            }
            if (isset($decodedShortcuts["position"]) && $decodedShortcuts["position"] === "prepend") {
                $globalShortcuts["position"] = "prepend";
            }
            if (isset($decodedShortcuts["shortcuts"]) && is_array($decodedShortcuts["shortcuts"])) {
                $globalShortcuts["shortcuts"] = $decodedShortcuts["shortcuts"];
            }
        }
    }
}

function yt_render_global_shortcuts($config) {
    if (!is_array($config) || !isset($config["shortcuts"]) || !is_array($config["shortcuts"])) return;
    $linkHtml = array();
    foreach ($config["shortcuts"] as $shortcut) {
        if (!is_array($shortcut)) continue;
        $label = (isset($shortcut["label"]) && is_string($shortcut["label"])) ? $shortcut["label"] : "";
        if ($label === "") continue;
        $action = (isset($shortcut["action"]) && is_string($shortcut["action"])) ? $shortcut["action"] : "";
        $href = (isset($shortcut["href"]) && is_string($shortcut["href"])) ? $shortcut["href"] : "";
        $safeLabel = htmlspecialchars($label, ENT_QUOTES, "UTF-8");
        $html = "";
        if ($action === "random") {
            $html = '<a href="javascript:void(0)" onclick=\'RandomPlaylist.select();\'>' . $safeLabel . '</a>';
        } elseif (preg_match('#^(https?:)?//#i', $href)) {
            $html = '<a target="_blank" href="' . htmlspecialchars($href, ENT_QUOTES, "UTF-8") . '">' . $safeLabel . '</a>';
        }
        if ($html === "") continue;
        $linkHtml[] = $html;
    }
    $heading = (isset($config["heading"]) && is_string($config["heading"])) ? trim($config["heading"]) : "";
    echo '<div class="global-shortcuts shortcut-card">' . "\n";
    if ($heading !== "") {
        echo '        <div class="shortcut-heading">' . htmlspecialchars($heading, ENT_QUOTES, "UTF-8") . "</div>\n";
    }
    if (count($linkHtml) > 0) {
        echo '        <div class="shortcut-row">' . yt_shortcut_row_html($linkHtml) . "</div>\n";
    }
    echo '        <div class="shortcut-row">' . yt_shortcut_row_html(array(
        '<a target="_blank" href="//www.youtube.com/watch?v=q1YVvndNyqM">[EMDR]</a>',
        '<a target="_blank" href="//www.youtube.com/watch?v=nMfPqeZjc2c">[White Noise Background]</a>',
    )) . "</div>\n";
    echo "      </div>\n";
}

function yt_shortcut_row_html($linkHtml) {
    $html = "";
    foreach ($linkHtml as $index => $link) {
        if ($index === 0) {
            $html .= $link;
        } else {
            $html .= '<span class="shortcut-pair"><span class="shortcut-sep">|</span>' . $link . '</span>';
        }
    }
    return $html;
}
?>
<script src="//code.jquery.com/jquery-2.1.4.min.js"></script>
<script src="//maxcdn.bootstrapcdn.com/bootstrap/3.3.4/js/bootstrap.min.js"></script>
<link href="<?php echo $prependPath; ?>assets/css/favs.css?v=25" rel="stylesheet"></link>
<link href="<?php echo $prependPath; ?>assets/css/collection-themes.css?v=13" rel="stylesheet"></link>
<script src="<?php echo $prependPath; ?>assets/js/favs.js"></script>
<script src="<?php echo $prependPath; ?>env/playlist-icons.js?v=11"></script>
<script src="<?php echo $prependPath; ?>env/playlist-actions.js?v=1"></script>
<?php include __DIR__ . "/env/icon-fonts.php"; ?>
<div id="favs">
  <?php include($prependPath."assets/templates/favs.php"); ?>

  <div class="favs-controls">
    <div class="quick-filters">
      <!-- Collection shortcuts: rendered from the open collection's { "shortcuts": [...] } row. See renderCollectionShortcuts(). -->
      <!-- Global shortcuts: config/global-shortcuts.json. position "prepend" sits above this block; "append" sits below it. -->
      <?php if ($globalShortcuts["position"] === "prepend") yt_render_global_shortcuts($globalShortcuts); ?>
      <div class="collection-shortcuts"></div>
      <?php if ($globalShortcuts["position"] !== "prepend") yt_render_global_shortcuts($globalShortcuts); ?>
    </div>

    <div class="filter-bar">
    <a class="filter-reset" href="javascript:void(0)" onclick='$("#playlist-filter").val("").trigger("input");'><i class="fa fa-eraser" style="color:rgba(122,0,0);"></i></a>
    <span>&nbsp;</span>
    <label for="playlist-filter" onclick='$("#playlist-filter").val(""); filterListItems("", $(".playlists-target")); saveFilteredForRefresh("");'>Filter:</label>
    <span class="playlist-filter-field">
      <input id="playlist-filter" class="playlist-filter" type="text" oninput="filterListItems($(event.target).val(), $('.playlists-target')); saveFilteredForRefresh($(event.target).val());" autocomplete="on" placeholder="term OR term OR...">
      <button type="button" class="filter-share" id="filter-share" onclick="shareFilteredView()" hidden aria-label="Share this filtered view"><i class="fas fa-share-alt" aria-hidden="true"></i></button>
    </span>
    </div>
  </div>

  <ul class="playlists-target">
  </ul>
</div>
<script>
// case insensitive jquery contains
jQuery.expr[':'].contains = function(a, i, m) {
  return jQuery(a).text().toUpperCase()
      .indexOf(m[3].toUpperCase()) >= 0;
};

var params = new URLSearchParams(window.location.search);
var currentCollection = params.get("favs") || "Default";
if(currentCollection==="favs") currentCollection = "Default";

function filterListItems(userFilterText, listItems) {
  let $allListItems = listItems.find("li");
  let $sectionHeaders = listItems.find("li.section-header");
  let $groupHeaders = listItems.find("li.section-group");

  if(userFilterText.length) {
    $allListItems.hide();

    var $filteredIn = null;
    var terms = userFilterText.split("OR").map(term => term.trim())
    terms.forEach(term=>{
      if(term.length===0) return true;

      var $matches = listItems.find(`li:not(.section-header):not(.section-group):contains('${term}')`);
      if($filteredIn===null) {
        $filteredIn = $matches;
      } else {
        $.merge($filteredIn, $matches);
      }
    })
    if($filteredIn!==null) {
      $filteredIn.show();
    }

    $sectionHeaders.each(function() {
      var $header = $(this);
      var $nextItems = $header.nextUntil('.section-header');
      var hasVisibleItems = $nextItems.filter(':visible').length > 0;
      if(hasVisibleItems) {
        $header.show();
      }
    });

    $groupHeaders.each(function() {
      var $header = $(this);
      var $nextItems = $header.nextUntil('.section-group');
      if($nextItems.filter(':visible').length > 0) {
        $header.show();
      }
    });
  } else {
    $allListItems.show();
    applySavedCategoryCollapse();
  }

  listItems.toggleClass("is-filtered", String(userFilterText || "").length > 0);

  syncCategoryBrowser();
  syncFilterShare(userFilterText);
  // All Topics is built from the sections still visible. Refresh it when the
  // filter changes, including when the box is cleared.
  scheduleParentSectionRefresh();
} // filterListItems

function syncFilterShare(userFilterText) {
  var hasTerm = String(userFilterText || "").trim().length > 0;
  $("#filter-share").prop("hidden", !hasTerm);
  $(".playlist-filter-field").toggleClass("is-shareable", hasTerm);
}

var parentSectionRefreshTimer = null;
function scheduleParentSectionRefresh() {
  if(parentSectionRefreshTimer) {
    clearTimeout(parentSectionRefreshTimer);
  }
  parentSectionRefreshTimer = setTimeout(function() {
    parentSectionRefreshTimer = null;
    if(window.parent && typeof window.parent.resizeIframeFavs === "function") {
      window.parent.resizeIframeFavs();
    }
  }, 50);
}

function saveFilteredForRefresh(userFilterText) {
  localStorage.setItem("YT__last-filtered", userFilterText);
} // saveFilteredForRefresh

function filteredViewShareUrl(term) {
  var loc = window.location;
  try {
    if(window.parent && window.parent.location) loc = window.parent.location;
  } catch(e) {}
  var url = new URL(loc.href);
  url.searchParams.set("search", term);
  if(currentCollection && currentCollection !== "Default") {
    url.searchParams.set("favs", currentCollection);
  } else {
    url.searchParams.delete("favs");
  }
  url.searchParams.delete("playlistId");
  url.searchParams.delete("playlistStart");
  url.searchParams.delete("playlistVideo");
  url.searchParams.delete("loop-video-id");
  url.searchParams.delete("fit-video");
  url.hash = "";
  return url.toString();
}

function copyFilteredViewLink(text) {
  if(navigator.clipboard && window.isSecureContext) {
    return navigator.clipboard.writeText(text).then(function() {
      return true;
    }, function() {
      return fallbackCopyFilteredViewLink(text);
    });
  }
  return Promise.resolve(fallbackCopyFilteredViewLink(text));
}

function fallbackCopyFilteredViewLink(text) {
  var field = document.createElement("textarea");
  field.value = text;
  field.setAttribute("readonly", "");
  field.style.position = "fixed";
  field.style.opacity = "0";
  document.body.appendChild(field);
  field.select();
  var copied = false;
  try {
    copied = document.execCommand("copy");
  } catch(err) {
    copied = false;
  }
  document.body.removeChild(field);
  return copied;
}

function shareFilteredView() {
  var term = String($("#playlist-filter").val() || "").trim();
  var $button = $("#filter-share");
  if(!term) {
    window.alert("Type a filter first. Then you can copy a link to that view.");
    return;
  }
  var confirmed = window.confirm("Copy this filtered view so you can share it with someone else?\n\n" + term);
  if(!confirmed) return;

  copyFilteredViewLink(filteredViewShareUrl(term)).then(function(copied) {
    if(!copied) {
      window.alert("The link could not be copied.");
      return;
    }
    var $icon = $button.find("i");
    $icon.attr("class", "fas fa-check");
    $button.attr("aria-label", "Copied");
    setTimeout(function() {
      $icon.attr("class", "fas fa-share-alt");
      $button.attr("aria-label", "Share this filtered view");
    }, 1600);
  });
}

function stripHtmlFromLabel(labelText) {
  return $("<div>").html(labelText).text();
}

function extractCategoriesFromPlaylistLabel(labelText) {
  var cleanText = stripHtmlFromLabel(labelText);
  var matches = String(cleanText || "").match(/\[([^\]]+)\]/g) || [];
  return matches
    .map(function(match) {
      return match.slice(1, -1).trim();
    })
    .filter(function(category) {
      return category.length > 0;
    });
}

var COLLAPSED_CATEGORIES_KEY = "YT__collapsed-playlist-categories";

function collapsedCategoriesStore() {
  try {
    var parsed = JSON.parse(localStorage.getItem(COLLAPSED_CATEGORIES_KEY) || "{}");
    return parsed && typeof parsed === "object" && !Array.isArray(parsed) ? parsed : {};
  } catch (e) {
    return {};
  }
}

function collapsedCategoriesForCurrentCollection() {
  var list = collapsedCategoriesStore()[currentCollection];
  return Array.isArray(list) ? list : [];
}

function isCategoryCollapsed(label) {
  return collapsedCategoriesForCurrentCollection().indexOf(label) !== -1;
}

function saveCategoryCollapsed(label, collapsed) {
  if(!label) return;
  var store = collapsedCategoriesStore();
  var list = Array.isArray(store[currentCollection]) ? store[currentCollection].slice() : [];
  var index = list.indexOf(label);
  if(collapsed && index === -1) list.push(label);
  if(!collapsed && index !== -1) list.splice(index, 1);
  store[currentCollection] = list;
  localStorage.setItem(COLLAPSED_CATEGORIES_KEY, JSON.stringify(store));
}

function categoryMemberItems($header) {
  return $header.nextUntil(".section-header, .section-group");
}

function applyCategoryCollapsed($header, collapsed) {
  var $label = $header.find(".section-label");
  $header.toggleClass("is-collapsed", collapsed);
  $label.attr("aria-expanded", collapsed ? "false" : "true");
  categoryMemberItems($header).toggle(!collapsed);
}

function applySavedCategoryCollapse() {
  $(".playlists-target li.section-header").each(function() {
    var $header = $(this);
    var label = $header.find(".section-label").attr("data-section-label") || "";
    applyCategoryCollapsed($header, isCategoryCollapsed(label));
  });
}

function toggleCategoryCollapsed($header) {
  var label = $header.find(".section-label").attr("data-section-label") || "";
  var collapsed = !$header.hasClass("is-collapsed");
  applyCategoryCollapsed($header, collapsed);
  saveCategoryCollapsed(label, collapsed);
  syncCategoryBrowser();
  if(window.parent && typeof window.parent.resizeIframeFavs === "function") {
    window.parent.resizeIframeFavs();
  }
}

function revealFavsElement(el) {
  var $el = $(el);
  if(!$el.length) return;
  var $item = $el.closest("li");
  var $header = $item.hasClass("section-header") ? $item : $item.prevAll(".section-header").first();
  if(!$header.length || !$header.hasClass("is-collapsed")) return;
  var label = $header.find(".section-label").attr("data-section-label") || "";
  applyCategoryCollapsed($header, false);
  saveCategoryCollapsed(label, false);
  syncCategoryBrowser();
  if(window.parent && typeof window.parent.resizeIframeFavs === "function") {
    window.parent.resizeIframeFavs();
  }
}
window.revealFavsElement = revealFavsElement;

function playlistRowIsListed($row, filtering) {
  if(filtering) return $row.css("display") !== "none";
  var $header = $row.prevAll(".section-header").first();
  if($header.length) return $header.css("display") !== "none";
  return $row.css("display") !== "none";
}

function getVisiblePlaylistCategories() {
  var categories = [];
  var seenCategories = {};
  var filtering = $(".playlists-target").hasClass("is-filtered");

  $(".playlists-target li").each(function() {
    var $row = $(this);
    if(!playlistRowIsListed($row, filtering)) {
      return true;
    }

    var $playlistLink = $row.find("a[data-playlist-id]").first();
    if(!$playlistLink.length) {
      return true;
    }

    extractCategoriesFromPlaylistLabel($playlistLink.text()).forEach(function(category) {
      if(seenCategories[category]) {
        return;
      }

      seenCategories[category] = true;
      categories.push(category);
    });
  });

  return categories;
}

function syncCategoryBrowser() {
  var categories = getVisiblePlaylistCategories();
  if(window.parent && typeof window.parent.renderCategoryBrowser === "function") {
    window.parent.renderCategoryBrowser(categories);
  }
}

function changeVideo(event) {
    event.preventDefault();
    var isChildHTMLAndNotLink = $(event.target)[0].tagName.toLowerCase()!=="a";
    var $el = isChildHTMLAndNotLink?$(event.target).closest("a"):$(event.target);
    var id = $el.attr("data-playlist-id");
    if(event.shiftKey && !event.altKey && !event.ctrlKey && !event.metaKey) {
      if(window.parent && typeof window.parent.buildPlaylistTabUrl === "function") {
        var tabUrl = window.parent.buildPlaylistTabUrl($el, id);
        if(tabUrl) {
          var tab = window.open(tabUrl, "_blank");
          if(tab) {
            try { tab.opener = null; } catch(err) {}
            if(typeof window.parent.pauseCurrentWindowPlayback === "function") {
              window.parent.pauseCurrentWindowPlayback();
            }
            if(typeof window.parent.hidePlaylistContextMenu === "function") {
              window.parent.hidePlaylistContextMenu(false);
            }
          }
        }
      }
      return;
    }
    var isPlaylistWantsShuffle = $el.text().toLowerCase().includes("(shuffle)") || $el.text().toLowerCase().includes("(shuffled)") // true or false
    console.log({isPlaylistWantsShuffle});
    if(isPlaylistWantsShuffle) {
      localStorage.setItem("YT__playlistWantsShuffle", "1");
    }
    window.parent.urlChange.playlist($el, id);
  }

  function playlistContextMenuPoint(event) {
    var x = event.clientX;
    var y = event.clientY;
    try {
      if(window.frameElement) {
        var rect = window.frameElement.getBoundingClientRect();
        x += rect.left;
        y += rect.top;
      }
    } catch(e) {}
    return { x: x, y: y };
  }

  $(document).on("contextmenu", "a[data-playlist-id]", function(event) {
    event.preventDefault();
    var $el = $(event.target).closest("a[data-playlist-id]");
    if(!$el.length || !window.parent || typeof window.parent.showPlaylistContextMenu !== "function") {
      return;
    }
    var point = playlistContextMenuPoint(event);
    window.parent.showPlaylistContextMenu(point.x, point.y, $el.attr("data-playlist-id"), $el.get(0));
  });

  $(document).on("pointerdown", function(event) {
    if(event.button === 2) {
      return;
    }
    if(window.parent && typeof window.parent.hidePlaylistContextMenu === "function") {
      window.parent.hidePlaylistContextMenu(false);
    }
  });

  $(document).on("keydown", function(event) {
    if(event.key === "Escape" && window.parent && typeof window.parent.hidePlaylistContextMenu === "function") {
      window.parent.hidePlaylistContextMenu(true);
    }
  });

  $(window).on("scroll", function() {
    if(window.parent && typeof window.parent.hidePlaylistContextMenu === "function") {
      window.parent.hidePlaylistContextMenu(false);
    }
  });

  $(document).on("contextmenu", function(event) {
    if($(event.target).closest("a[data-playlist-id]").length) {
      return;
    }
    if(window.parent && typeof window.parent.hidePlaylistContextMenu === "function") {
      window.parent.hidePlaylistContextMenu(false);
    }
  });

function isGuideHttpUrl(value) {
  try {
    var url = new URL(value, window.location.href);
    return url.protocol === "https:" || url.protocol === "http:";
  } catch (err) {
    return false;
  }
}

function openPlaylistGuide(event) {
  event.preventDefault();
  var $el = $(event.target).closest("a");
  var url = $el.attr("data-open");
  var instructions = $el.data("instructions") || "";
  if(isGuideHttpUrl(url)) {
    var tab = window.open(url, "_blank");
    if(tab) tab.opener = null;
  }
  if(window.parent && typeof window.parent.showPlaylistGuide === "function") {
    window.parent.showPlaylistGuide(instructions);
  }
}

// Fetch and render list of playlists

function fetchPlaylist(calledCollection) {
    if(calledCollection)
      currentCollection = calledCollection;

    // debugger;

    // Private collections are never fetched as static files; they go through
    // private-favs.php, which only answers after the password was entered.
    if(isPrivateCollection(currentCollection)) {
      fetchPrivateCollection(currentCollection);
      return;
    }

    $.ajax({
        url: "./favs/" + currentCollection + ".json",
        method:"GET",
        cache: false,
        success: function(data, status) {
          if(data) {
            window.collection = data;
            applyCollectionTheme(getCollectionTheme(window.collection));
            renderPlaylists(window.collection);
          }
        }
    });
  } // fetchPlaylist

  // Collection themes: a row like { "theme": "matrix-green" } picks a preset from
  // assets/css/collection-themes.css. No row (or an unknown name) = youtube-red.
  var COLLECTION_THEMES = ["youtube-red", "matrix-green", "monochrome", "velvet"];

  function getCollectionTheme(collection) {
    if(!Array.isArray(collection)) return "youtube-red";
    for(var i = 0; i < collection.length; i++) {
      var row = collection[i];
      if(row && typeof row.theme === "string") {
        var theme = row.theme.trim();
        return COLLECTION_THEMES.indexOf(theme) !== -1 ? theme : "youtube-red";
      }
    }
    return "youtube-red";
  }

  // Collection shortcuts: a row like
  //   { "shortcuts": [ { "label": "Travel" }, { "label": "Comedy/Wake", "filter": "Comedy" }, { "label": "Marvel", "row": 2 } ] }
  // Collection shortcuts for the open collection. Global shortcuts from config/global-shortcuts.json sit above or below this block, from that file's position.
  // label shows in [brackets]. filter is the text put in the Filter box (default: label); clicking again clears it.
  // open, instead of a filter, opens that URL in a new tab. row picks the line (default 1); lines show in number order.
  // "plain": true shows the label without brackets (for emoji shortcuts such as 👀).
  // "note": a string. When set, an info icon beside the shortcut opens a popover with that note.
  // Headings: an entry { "heading": "Mental State", "rows": [ [ { "label": "Sleep" } ], [ ... ] ] } starts a group.
  // Each inner array is one line of shortcuts. A plain shortcut listed after a heading starts a new group
  // with no heading. Plain shortcuts before the first heading also form a group with no heading.
  function getCollectionShortcuts(collection) {
    if(!Array.isArray(collection)) return [];
    for(var i = 0; i < collection.length; i++) {
      var row = collection[i];
      if(row && Array.isArray(row.shortcuts)) return row.shortcuts;
    }
    return [];
  }

  function toggleShortcutFilter(value) {
    var $filterInput = $("#playlist-filter");
    $filterInput.val($filterInput.val() !== value ? value : "");
    $filterInput.trigger("input");
    // A shortcut that applied a filter scrolls to the playlists, so they are easy to open.
    // Clicking it again clears the filter and leaves the page where it is.
    if($filterInput.val() === value) scrollToFilteredPlaylists();
  }

  // Scrolls the page so the first visible playlist (or its section header) sits just below the sticky nav.
  // Inside the player page the parent scrolls; opened on its own, this page scrolls itself.
  function scrollToFilteredPlaylists() {
    // Let the list and the iframe finish resizing after the filter before measuring.
    requestAnimationFrame(function() {
      requestAnimationFrame(function() {
        var $list = $(".playlists-target");
        var $first = $list.find("li").filter(function() {
          return $(this).css("display") !== "none";
        }).first();
        var el = ($first.length ? $first : $list)[0];
        if(!el) return;

        try {
          if(window.parent && window.parent !== window) {
            if(typeof window.parent.resizeIframeFavs === "function") window.parent.resizeIframeFavs();
            if(typeof window.parent.scrollPageToFavsElement === "function") {
              window.parent.scrollPageToFavsElement(el, true);
              return;
            }
          }
        } catch(err) {}

        var reduceMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        if(typeof el.scrollIntoView === "function") {
          el.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "start" });
        }
      });
    });
  }

  // Splits the shortcuts list into ordered groups: { heading: string|null, rows: { lineNumber: [shortcuts] } }.
  function groupCollectionShortcuts(shortcuts) {
    var groups = [];
    var current = { heading: null, rows: {} };
    function addToLine(group, lineNumber, shortcut) {
      if(!shortcut || typeof shortcut.label !== "string" || !shortcut.label.trim()) return;
      if(!(lineNumber >= 1)) lineNumber = 1;
      (group.rows[lineNumber] = group.rows[lineNumber] || []).push(shortcut);
    }
    shortcuts.forEach(function(entry) {
      if(!entry) return;
      if(typeof entry.heading === "string") {
        if(current.heading !== null || Object.keys(current.rows).length) groups.push(current);
        current = { heading: entry.heading.trim(), rows: {} };
        if(Array.isArray(entry.rows)) {
          entry.rows.forEach(function(line, index) {
            if(!Array.isArray(line)) return;
            line.forEach(function(shortcut) { addToLine(current, index + 1, shortcut); });
          });
        }
        return;
      }
      // A plain shortcut after a heading starts a new group with no heading.
      if(current.heading !== null) {
        groups.push(current);
        current = { heading: null, rows: {} };
      }
      var rowNumber = parseInt(entry.row, 10);
      addToLine(current, rowNumber >= 1 ? rowNumber : 1, entry);
    });
    if(current.heading !== null || Object.keys(current.rows).length) groups.push(current);
    return groups;
  }

  function buildShortcutLink(shortcut) {
    var label = shortcut.label.trim();
    var $a = $("<a></a>").text(shortcut.plain === true ? label : "[" + label + "]");
    var openUrl = (typeof shortcut.open === "string") ? shortcut.open.trim() : "";
    if(openUrl && isGuideHttpUrl(openUrl)) {
      $a.attr({ href: openUrl, target: "_blank", rel: "noopener" });
    } else {
      var filter = (typeof shortcut.filter === "string" && shortcut.filter.trim()) ? shortcut.filter.trim() : label;
      $a.attr("href", "javascript:void(0)").on("click", function() { toggleShortcutFilter(filter); });
    }
    return $a;
  }

  function shortcutNoteText(shortcut) {
    return (shortcut && typeof shortcut.note === "string") ? shortcut.note.trim() : "";
  }

  function closeShortcutNotePopover() {
    var $panel = $("#shortcut-note-popover");
    if(!$panel.length || $panel.prop("hidden")) return;
    $panel.prop("hidden", true);
    $(".shortcut-note-btn[aria-expanded='true']").attr("aria-expanded", "false");
  }

  function positionShortcutNotePopover($btn) {
    var $panel = $("#shortcut-note-popover");
    var btn = $btn[0];
    var panel = $panel[0];
    if(!btn || !panel) return;
    var rect = btn.getBoundingClientRect();
    var width = panel.offsetWidth;
    var height = panel.offsetHeight;
    var pad = 8;
    var left = rect.left + (rect.width / 2) - (width / 2) + window.scrollX;
    var top = rect.bottom + 8 + window.scrollY;
    left = Math.max(pad + window.scrollX, Math.min(left, window.scrollX + window.innerWidth - width - pad));
    if(rect.bottom + 8 + height > window.innerHeight - pad && rect.top - height - 8 > pad) {
      top = rect.top - height - 8 + window.scrollY;
    }
    $panel.css({ left: left + "px", top: top + "px" });
  }

  function ensureShortcutNotePopover() {
    if($("#shortcut-note-popover").length) return;
    var $panel = $(
      '<div id="shortcut-note-popover" class="shortcut-note-popover" role="dialog" aria-label="Shortcut note" tabindex="-1" hidden>' +
        '<div class="shortcut-note-popover__text"></div>' +
      "</div>"
    );
    $("body").append($panel);
    $(document).on("click.shortcutNote", function(event) {
      if($(event.target).closest("#shortcut-note-popover, .shortcut-note-btn").length) return;
      closeShortcutNotePopover();
    });
    $(document).on("keydown.shortcutNote", function(event) {
      if(event.key === "Escape") closeShortcutNotePopover();
    });
    $(window).on("resize.shortcutNote scroll.shortcutNote", function() {
      var $open = $(".shortcut-note-btn[aria-expanded='true']");
      if($open.length) positionShortcutNotePopover($open.first());
    });
  }

  function openShortcutNotePopover($btn, note) {
    ensureShortcutNotePopover();
    var $panel = $("#shortcut-note-popover");
    var alreadyOpen = !$panel.prop("hidden") && $btn.attr("aria-expanded") === "true";
    closeShortcutNotePopover();
    if(alreadyOpen) return;
    $panel.find(".shortcut-note-popover__text").text(note);
    $panel.prop("hidden", false);
    $btn.attr("aria-expanded", "true");
    positionShortcutNotePopover($btn);
    $panel.trigger("focus");
  }

  function buildShortcutNoteButton(shortcut) {
    var note = shortcutNoteText(shortcut);
    if(!note) return null;
    var label = shortcut.label.trim();
    var $btn = $('<button type="button" class="shortcut-note-btn" aria-expanded="false"></button>');
    $btn.attr("aria-label", "Note for " + label);
    $btn.append('<i class="fa fa-info-circle" aria-hidden="true"></i>');
    $btn.on("click", function(event) {
      event.preventDefault();
      event.stopPropagation();
      openShortcutNotePopover($btn, note);
    });
    return $btn;
  }

  function buildShortcutItem(shortcut) {
    var $link = buildShortcutLink(shortcut);
    var $noteBtn = buildShortcutNoteButton(shortcut);
    if(!$noteBtn) return $link;
    return $('<span class="shortcut-with-note"></span>').append($link, $noteBtn);
  }

  function buildShortcutHeading(heading) {
    var $heading = $('<div class="shortcut-heading"></div>');
    var icon = (typeof window.playlistIconHtml === "function") ? window.playlistIconHtml(heading) : "";
    if(icon) $heading.append(icon);
    $heading.append($('<span class="shortcut-heading-label"></span>').text(heading));
    return $heading;
  }

  function decorateShortcutHeadings() {
    $(".shortcut-heading").each(function() {
      var $heading = $(this);
      if($heading.find(".playlist-icon").length) return;
      var label = $heading.text().trim();
      if(!label) return;
      var icon = (typeof window.playlistIconHtml === "function") ? window.playlistIconHtml(label) : "";
      if(!icon) return;
      $heading.empty();
      $heading.append(icon);
      $heading.append($('<span class="shortcut-heading-label"></span>').text(label));
    });
  }

  function renderCollectionShortcuts(collection) {
    var $target = $(".collection-shortcuts");
    closeShortcutNotePopover();
    $target.empty();

    groupCollectionShortcuts(getCollectionShortcuts(collection)).forEach(function(group) {
      var rowNumbers = Object.keys(group.rows).map(Number).sort(function(a, b) { return a - b; });
      if(!rowNumbers.length) return;

      var $card = $('<div class="shortcut-card"></div>');
      if(group.heading) {
        $card.append(buildShortcutHeading(group.heading));
      }
      rowNumbers.forEach(function(rowNumber) {
        var $row = $('<div class="shortcut-row"></div>');
        group.rows[rowNumber].forEach(function(shortcut, index) {
          var $item = buildShortcutItem(shortcut);
          if(index === 0) {
            $row.append($item);
          } else {
            $row.append(
              $('<span class="shortcut-pair"></span>')
                .append('<span class="shortcut-sep">|</span>')
                .append($item)
            );
          }
        });
        $card.append($row);
      });
      $target.append($card);
    });
    decorateShortcutHeadings();
  }

  // Applies the theme to this iframe and to the parent page around it.
  function applyCollectionTheme(theme) {
    document.documentElement.setAttribute("data-yt-theme", theme);
    try {
      if(window.parent && window.parent !== window) {
        window.parent.document.documentElement.setAttribute("data-yt-theme", theme);
      }
    } catch(err) {}
  }

  function isPrivateCollection(name) {
    return typeof name === "string" && name.indexOf("Private") === 0;
  }

  function fetchPrivateCollection(name) {
    $.ajax({
        url: "./private-favs.php",
        method: "GET",
        data: { action: "collection", favs: name },
        dataType: "json",
        cache: false,
        success: function(data) {
          if(data) {
            window.collection = data;
            applyCollectionTheme(getCollectionTheme(window.collection));
            renderPlaylists(window.collection);
          }
        },
        error: function(xhr) {
          if(xhr.status === 401) {
            renderPrivateUnlockForm(name, "");
          } else if(xhr.status === 404) {
            renderPrivateMessage("That private collection was not found.");
          } else {
            renderPrivateMessage("Could not load this private collection.");
          }
        }
    });
  }

  function renderPrivateMessage(message) {
    applyCollectionTheme("monochrome");
    renderCollectionShortcuts([]);
    var $target = $(".playlists-target");
    $target.html("");
    $target.append($('<li class="not-link private-unlock-message"></li>').text(message));
    syncCategoryBrowser();
    resizeIframeNow();
  }

  // The password is only sent to the server; nothing private is in this page until it says yes.
  function buildPrivateUnlockForm(titleText, message, onUnlocked) {
    var $form = $('<form class="private-unlock-form" autocomplete="on"></form>');
    $form.append($('<p class="private-unlock-title"></p>').append('<i class="fa fa-lock" aria-hidden="true"></i> ').append(document.createTextNode(titleText)));
    var $user = $('<input type="text" name="username" autocomplete="username" value="private-playlists" hidden>');
    var $input = $('<input type="password" name="password" class="private-unlock-input" autocomplete="current-password" placeholder="Password" required>');
    var $button = $('<button type="submit" class="private-unlock-btn">Unlock</button>');
    var $msg = $('<p class="private-unlock-error" role="alert"></p>').text(message || "");
    $form.append($user, $input, $button, $msg);
    $form.on("submit", function(event) {
      event.preventDefault();
      $button.prop("disabled", true);
      $msg.text("");
      $.ajax({
        url: "./private-favs.php?action=login",
        method: "POST",
        data: { password: $input.val() },
        dataType: "json",
        cache: false,
        success: function() {
          $input.val("");
          onUnlocked();
        },
        error: function(xhr) {
          $button.prop("disabled", false);
          $input.val("").trigger("focus");
          var body = xhr.responseJSON || {};
          if(xhr.status === 429) {
            var mins = Math.max(1, Math.ceil((body.retryAfter || 60) / 60));
            $msg.text("Too many wrong passwords. Try again in about " + mins + " min.");
          } else if(xhr.status === 503) {
            $msg.text("Private collections are not set up on the server yet.");
          } else {
            $msg.text("Wrong password.");
          }
        }
      });
    });
    return $form;
  }

  function renderPrivateUnlockForm(name, message) {
    applyCollectionTheme("monochrome");
    renderCollectionShortcuts([]);
    var $target = $(".playlists-target");
    $target.html("");
    var $li = $('<li class="not-link private-unlock"></li>');
    var $form = buildPrivateUnlockForm('"' + name + '" is private.', message, function() {
      fetchPrivateCollection(name);
    });
    $li.append($form);
    $target.append($li);
    syncCategoryBrowser(); // hides the tag panel: nothing to list while locked
    resizeIframeNow();
    $form.find(".private-unlock-input").trigger("focus");
  }

  // Clicked a blurred (locked) collection in the collections panel. After unlocking,
  // the panel is reloaded from list-favs.php, which now returns the real names.
  function promptPrivateUnlock() {
    var $contents = $("#modal-more .contents");
    $contents.find(".private-unlock-form").remove();
    var $form = buildPrivateUnlockForm("Enter the password to see private collections.", "", function() {
      if(window.parent && typeof window.parent.openFavCollectionsPanel === "function") {
        window.parent.openFavCollectionsPanel();
      }
    });
    $contents.prepend($form);
    resizeIframeNow();
    $form.find(".private-unlock-input").trigger("focus");
  }

  // Locks private collections again (ends the session on the server).
  function lockPrivateCollections() {
    $.ajax({
      url: "./private-favs.php?action=logout",
      method: "POST",
      cache: false,
      complete: function() {
        closeFavCollectionsPanel();
        if(isPrivateCollection(currentCollection)) {
          renderPrivateUnlockForm(currentCollection, "Locked.");
        }
      }
    });
  }
  function appendSectionHeader($playlistContainer, sectionCategory, seenCategories, currentGroup) {
    if(!sectionCategory || seenCategories[sectionCategory]) return;
    seenCategories[sectionCategory] = true;

    var sectionId = 'section-' + sectionCategory.toLowerCase().replace(/[^a-z0-9]+/g, '-');
    var $sectionHeader = $('<li class="section-header"></li>');
    var $sectionLabel = $('<button type="button" class="section-label"></button>')
      .attr('data-section-id', sectionId)
      .attr('id', sectionId)
      .attr('data-section-label', sectionCategory)
      .attr('data-section-group', currentGroup || '')
      .attr('aria-expanded', 'true');
    $sectionLabel.append('<i class="fa fa-chevron-down section-collapse-icon" aria-hidden="true"></i>');
    var sectionIcon = (typeof window.playlistIconHtml === "function") ? window.playlistIconHtml(sectionCategory) : "";
    if (sectionIcon) $sectionLabel.append(sectionIcon);
    $sectionLabel.append(document.createTextNode('[' + sectionCategory + ']'));
    $sectionHeader.append($sectionLabel);
    $playlistContainer.append($sectionHeader);
  }

  function renderPlaylists(collection) {
    var $playlistContainer = $(".playlists-target");
    $playlistContainer.html("");
    renderCollectionShortcuts(collection);

    var seenCategories = {};
    var currentGroup = "";

    for(var i =0; i<collection.length; i++) {
        var playlistObject = collection[i];
        if(!playlistObject || (typeof playlistObject.theme==="string" && typeof playlistObject.name==="undefined" && typeof playlistObject.id==="undefined")) {
          continue; // theme row: styling only, not a list entry
        }
        if(Array.isArray(playlistObject.shortcuts) && typeof playlistObject.name==="undefined" && typeof playlistObject.id==="undefined") {
          continue; // shortcuts row: links above the list, not a list entry
        }
        var groupName = (typeof playlistObject.group==="string") ? playlistObject.group.trim() : "";
        if(groupName) {
          currentGroup = groupName;
          var $groupHeader = $('<li class="section-group"></li>');
          $groupHeader.append($('<h2 class="section-group-label"></h2>').text(currentGroup));
          $playlistContainer.append($groupHeader);
          continue;
        }

        var id = (typeof playlistObject.id!=="undefined")?playlistObject.id:-1;
        var name = playlistObject.name || "";
        var openUrl = (typeof playlistObject.open==="string") ? playlistObject.open.trim() : "";
        var explicitSection = (typeof playlistObject.section==="string") ? playlistObject.section.trim() : "";
        if(explicitSection && id===-1 && !openUrl) {
          appendSectionHeader($playlistContainer, explicitSection, seenCategories, currentGroup);
          continue;
        }

        var categories = extractCategoriesFromPlaylistLabel(name);
        var primaryCategory = categories.length > 0 ? categories[0] : null;
        var sectionCategory = primaryCategory;

        appendSectionHeader($playlistContainer, sectionCategory, seenCategories, currentGroup);

        var li = $("<li></li>")
        var a = $("<a></a>");

        a.attr("href","javascript:void(0);");
        if(openUrl) {
          a.attr("data-open", openUrl);
          a.data("instructions", playlistObject.instructions || "");
          a.attr("onclick", "openPlaylistGuide(event)");
        } else if(id===-1) {
          a.addClass('not-link')
          li.addClass('not-link')
        } else if(id) {
          a.attr("data-playlist-id",id);
          a.attr("onclick", "changeVideo(event)");
        } 
        var playlistIcon = (typeof window.playlistIconHtml === "function") ? window.playlistIconHtml(name) : "";
        a.html(playlistIcon + name);

        li.append(a);
        var actionHtml = (typeof window.playlistActionHtml === "function")
          ? window.playlistActionHtml(name, primaryCategory)
          : "";
        if (actionHtml) {
          li.addClass("playlist-row--has-action");
          li.append(actionHtml);
        }
        $playlistContainer.append(li);
      }

      // ?search= or ?filter= on this frame or the player page wins over the last filter saved in this browser.
      // The list is built here, after the JSON loads, so this is the moment the box can actually filter it.
      function playlistSearchTerm(searchParams) {
        return searchParams.get("search") || searchParams.get("filter") || "";
      }
      var urlSearch = "";
      try {
        urlSearch = playlistSearchTerm(new URLSearchParams(window.parent.location.search));
      } catch (e) {}
      if(!urlSearch) {
        urlSearch = playlistSearchTerm(params);
      }
      urlSearch = String(urlSearch).trim();
      let lastFiltered = localStorage.getItem("YT__last-filtered");
      let $filterInput = $("#playlist-filter");
      let initialFilter = urlSearch || lastFiltered || "";
      if(initialFilter.length) {
          $filterInput.val(initialFilter);
          filterListItems(initialFilter, $playlistContainer);
      } else {
          applySavedCategoryCollapse();
          syncCategoryBrowser();
      }

      resizeIframeNow();

      // Let the player re-check "(Shuffled)" / "(Chronological)" in the open playlist's name
      if(window.parent && typeof window.parent.syncPlaylistModeOverride === "function") {
        window.parent.syncPlaylistModeOverride();
      }
  } // renderPlaylists

  function resizeIframeNow() {
    window.parent.resizeIframeFavs();
  }

  function closeFavCollectionsPanel() {
    var $panel = $("#modal-more");
    $panel.addClass("fade").attr("aria-hidden", "true");
    resizeIframeNow();
  }

$(document).ready(function(){
  $(".playlists-target").on("click", ".section-header .section-label", function(event) {
    event.preventDefault();
    toggleCategoryCollapsed($(this).closest(".section-header"));
  });
  fetchPlaylist();
});

</script>
<style>
  a.not-link {
    color: gray !important;
    text-decoration: none;
    cursor: default;
  }
  li.not-link {
    list-style-type: none;
    margin-bottom: 5px;
  }
  .private-unlock-form {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin: 10px 0;
  }
  .private-unlock-title {
    flex-basis: 100%;
    margin: 0;
    font-weight: 600;
    color: #5a1a20;
  }
  .private-unlock-input {
    padding: 6px 10px;
    border: 1px solid rgba(188, 35, 46, 0.25);
    border-radius: 8px;
    min-width: 180px;
  }
  .private-unlock-btn {
    padding: 6px 12px;
    border: 1px solid rgba(188, 35, 46, 0.3);
    border-radius: 8px;
    background: #fff;
    color: #8e1823;
    font-weight: 600;
    cursor: pointer;
  }
  .private-unlock-error {
    flex-basis: 100%;
    margin: 0;
    min-height: 1em;
    color: #bc232e;
  }
  /* Lock action: the last tile of the collections grid, in a lighter "action" style. */
  .fav-collections-lock-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.45em;
    width: 100%;
    /* As tall as a one-line collection tile, despite the smaller font. */
    min-height: calc(var(--type-action, 0.944rem) * 1.35 + 20px);
    padding: 9px 12px;
    border: 1px dashed rgba(188, 35, 46, 0.34);
    border-radius: 10px;
    background: transparent;
    color: #6d6170;
    font-family: inherit;
    font-size: var(--type-label, 0.833rem);
    font-style: italic;
    font-weight: 500;
    letter-spacing: 0.01em;
    line-height: 1.35;
    text-align: center;
    cursor: pointer;
  }
  .fav-collections-lock-btn:hover {
    border-color: rgba(188, 35, 46, 0.55);
    background: rgba(188, 35, 46, 0.05);
    color: #8e1823;
  }
  .fav-collections-lock-btn:focus-visible {
    outline: 2px solid rgba(188, 35, 46, 0.45);
    outline-offset: 2px;
  }
</style>