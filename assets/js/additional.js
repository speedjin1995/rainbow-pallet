function formatDate(date) {
    const day = ('0' + date.getDate()).slice(-2);
    const month = ('0' + (date.getMonth() + 1)).slice(-2);
    const year = date.getFullYear();
    const hours = ('0' + date.getHours()).slice(-2);
    const minutes = ('0' + date.getMinutes()).slice(-2);
    const seconds = ('0' + date.getSeconds()).slice(-2);
    const ampm = date.getHours() >= 12 ? 'PM' : 'AM';

    //return `${day}/${month}/${year} ${hours}:${minutes}:${seconds} ${ampm}`;
    return `${year}-${month}-${day}`;
}

function formatDate2(date) {
    const day = ('0' + date.getDate()).slice(-2);
    const month = ('0' + (date.getMonth() + 1)).slice(-2);
    const year = date.getFullYear();
    const hours = ('0' + date.getHours()).slice(-2);
    const minutes = ('0' + date.getMinutes()).slice(-2);
    const seconds = ('0' + date.getSeconds()).slice(-2);
    const ampm = date.getHours() >= 12 ? 'PM' : 'AM';

    //return `${day}/${month}/${year} ${hours}:${minutes}:${seconds} ${ampm}`;
    return `${day}-${month}-${year}`;
}

function formatDate3(date) {
    const day = ('0' + date.getDate()).slice(-2);
    const month = ('0' + (date.getMonth() + 1)).slice(-2);
    const year = date.getFullYear();
    const hours = ('0' + date.getHours()).slice(-2);
    const minutes = ('0' + date.getMinutes()).slice(-2);
    const seconds = ('0' + date.getSeconds()).slice(-2);
    const ampm = date.getHours() >= 12 ? 'PM' : 'AM';

    return `${day}/${month}/${year} ${hours}:${minutes}:${seconds} ${ampm}`;
}

// ─── Null-safe display helpers ──────────────────────────────────────────────
// Use these when building HTML from row data so null / undefined never shows as "null".

// Value as is, or "" when null / undefined (0 is kept)
function displayValue(value) {
    return value === null || value === undefined ? '' : value;
}

// Number with fixed decimals; "" when it isn't a number
function displayNumber(value, decimals) {
    var number = parseFloat(value);
    return isNaN(number) ? '' : number.toFixed(decimals);
}

// Value followed by a unit (e.g. displayUnit(row.balance, 'KG') -> "100 KG"); "" when empty
function displayUnit(value, unit) {
    return value === null || value === undefined || value === '' ? '' : value + ' ' + unit;
}

// KG weight shown in MT (optionally with fixed decimals); "" when missing
function displayWeightMT(value, decimals) {
    var weight = parseFloat(value);
    if (isNaN(weight)) {
        return '';
    }
    var mt = weight / 1000;
    return (decimals === undefined ? mt : mt.toFixed(decimals)) + ' MT';
}

// KG weight shown in an item's UOM (perMt = UOM units in 1 MT, e.g. 3000 KG -> "3000 KG"); MT when no UOM
function displayWeightUom(value, uom, perMt, decimals) {
    if (!uom || !perMt) {
        return displayWeightMT(value, decimals);
    }
    var weight = parseFloat(value);
    if (isNaN(weight)) {
        return '';
    }
    var qty = parseFloat((weight / 1000 * perMt).toFixed(6));
    return (decimals === undefined ? qty : qty.toFixed(decimals)) + ' ' + uom;
}

// Per MT price shown per item UOM (e.g. 100 per MT -> "0.10" per KG): at least 2 decimals, up to 6; "" when not a number
function displayPricePerUom(pricePerMt, perMt) {
    var price = parseFloat(pricePerMt) / (parseFloat(perMt) || 1);
    if (isNaN(price)) {
        return '';
    }
    return price.toFixed(6).replace(/(\.\d\d\d*?)0+$/, '$1');
}

// "code - name", or just the part that exists; "" when both are empty
function displayPair(code, name) {
    return [displayValue(code), displayValue(name)].filter(function (part) {
        return part !== '';
    }).join(' - ');
}

// ─── Table cell helpers (master data lists) ─────────────────────────────────

// Text made safe to put inside HTML; "" when empty
function escapeHtml(text) {
    return jQuery('<span>').text(displayValue(text)).html();
}

// Text made safe for an HTML attribute such as title="..."
function escapeAttr(text) {
    return escapeHtml(text).replace(/"/g, '&quot;');
}

// Grey dash for cells with no data, so blanks don't look like a broken layout
function emptyCell() {
    return '<span class="text-muted">–</span>';
}

// Main value on top, optional grey sub-line underneath
function stackedCell(main, sub) {
    if (!main && !sub) {
        return emptyCell();
    }
    if (!main) {
        return escapeHtml(sub);
    }
    var html = '<div>' + escapeHtml(main) + '</div>';
    if (sub) {
        html += '<div class="text-muted fs-12">' + escapeHtml(sub) + '</div>';
    }
    return html;
}

// Bold main value with a grey sub-line (e.g. name over code); extraHtml goes after the main value
function titleCell(main, sub, extraHtml) {
    var html = '<div class="fw-semibold">' + escapeHtml(main) + (extraHtml || '') + '</div>';
    if (sub) {
        html += '<div class="text-muted fs-12">' + escapeHtml(sub) + '</div>';
    }
    return html;
}

// One line per [prefixHtml, value] pair, empty values skipped
function listCell(items) {
    var html = items.filter(function (item) {
        return item[1];
    }).map(function (item) {
        return '<div>' + item[0] + escapeHtml(item[1]) + '</div>';
    }).join('');
    if (!html) {
        return emptyCell();
    }
    return html;
}

// Bulk Delete button (#multiDeactivate or #multiDelete): disabled until rows in the list table are ticked, shows the count.
// The list table is the one whose header holds #selectAllCheckbox.
// Opt-in: only pages whose Delete button has the <span id="selectedCount"> are changed.
function updateBulkDelete() {
    var button = jQuery('#multiDeactivate, #multiDelete');
    if (!button.length || !jQuery('#selectedCount').length) {
        return;
    }
    var count = jQuery('#selectAllCheckbox').closest('table').find('tbody input[type="checkbox"]:checked').length;
    button.prop('disabled', count === 0);
    if (count > 0) {
        jQuery('#selectedCount').text('(' + count + ')');
    } else {
        jQuery('#selectedCount').text('');
    }
}

if (window.jQuery) {
    jQuery(function ($) {
        $(document).on('change', 'tbody input[type="checkbox"]', updateBulkDelete);
        $(document).on('draw.dt', updateBulkDelete);
    });
}

// Action column permission note (actionPermissionNote() in php/requires/permissions.php).
// Delegated from body so the icon's tooltip also works on copies DataTables Responsive adds
// to a collapsed row, not just the one in the column header.
if (window.bootstrap && bootstrap.Tooltip && document.body) {
    new bootstrap.Tooltip(document.body, { selector: '.action-permission-note' });
}

// DataTables: show "" instead of null in every table cell (no "Requested unknown parameter" warning)
if (window.jQuery) {
    jQuery(function ($) {
        if ($.fn.dataTable) {
            $.fn.dataTable.defaults.column.sDefaultContent = '';
        }
    });
}

// DataTables: refit every visible table when the content area changes width.
// Collapsing / expanding the sidebar (also done by the theme on window resize / zoom) resizes the
// content without a window resize that DataTables Responsive sees, so its columns were left
// sized for the old width and the table overflowed the card.
if (window.jQuery && window.ResizeObserver) {
    jQuery(function ($) {
        var mainContent = document.querySelector('.main-content');
        if (!mainContent) {
            return;
        }

        var lastWidth = mainContent.clientWidth;
        var adjustTimer = null;

        new ResizeObserver(function () {
            var width = mainContent.clientWidth;
            if (width === lastWidth) {
                return;
            }
            lastWidth = width;

            // wait for the sidebar transition to finish before measuring
            clearTimeout(adjustTimer);
            adjustTimer = setTimeout(function () {
                if (!$.fn.dataTable) {
                    return;
                }
                var tables = $.fn.dataTable.tables({ visible: true, api: true });
                tables.columns.adjust();
                if (tables.responsive) {
                    tables.responsive.recalc();
                }
            }, 150);
        }).observe(mainContent);
    });
}