/* Reminder: always indent with 4 spaces (no tabs). */
// +---------------------------------------------------------------------------+
// | Geeklog 2.0                                                               |
// +---------------------------------------------------------------------------+
// | javascript functions to support the online configuration manager          |
// |                                                                           |
// +---------------------------------------------------------------------------+
// | Copyright (C) 2005-2010 by the following authors:                         |
// |                                                                           |
// | Authors: Aaron Blankstein  - kantai AT gmail DOT com                      |
// |          Akeda Bagus       - admin AT gedex DOT web DOT id                |
// +---------------------------------------------------------------------------+
// |                                                                           |
// | This program is free software; you can redistribute it and/or             |
// | modify it under the terms of the GNU General Public License               |
// | as published by the Free Software Foundation; either version 2            |
// | of the License, or (at your option) any later version.                    |
// |                                                                           |
// | This program is distributed in the hope that it will be useful,           |
// | but WITHOUT ANY WARRANTY; without even the implied warranty of            |
// | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the             |
// | GNU General Public License for more details.                              |
// |                                                                           |
// | You should have received a copy of the GNU General Public License         |
// | along with this program; if not, write to the Free Software Foundation,   |
// | Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, USA.           |
// |                                                                           |
// +---------------------------------------------------------------------------+

var geeklog;

geeklog = geeklog || {};

// Since jQuery UI v1.10.0, tabs.length(), tabs.add(), tabs.remove(),
// tabs.select(), tabs.show() methods and select event are removed.
geeklog.admin = {
    configuration: {
        // Only the tab headers count (2026-11-30): find('li') also counted the
        // items of the "More.." drop-down list, so tabs were removed at wrong
        // positions and lost when the window was resized.
        getTabItems: function (tabs) {
            return $(tabs).children('ul').first().children('li');
        },

        getTabLength: function (tabs) {
            return this.getTabItems(tabs).length;
        },

        addTab: function (tabs, url, text, index) {
            var newItem = $('<li><a href="' + url + '">' + text + '</a></li>');
            var items = this.getTabItems(tabs);

            if (index < items.length) {
                // insertBefore: newItem.before() on a detached item inserted nothing
                newItem.insertBefore(items.eq(index));
            } else {
                newItem.appendTo($(tabs).children('ul').first());
            }

            tabs.tabs('refresh');
        },

        removeTab: function (tabs, index) {
            this.getTabItems(tabs).eq(index).remove();
            tabs.tabs('refresh');
        }
    }
};

// custom autocomplete with categories
var minLength = 10;
$.widget("custom.search_config", $.ui.autocomplete, {
    _renderMenu: function( ul, items ) {
        var self = this,
            currentCategory = "";

        $.each( items, function( index, item ) {
            if ( index > minLength ) {
                return false;
            } else {
                if ( item.category != currentCategory ) {
                    ul.append( "<li class='ui-autocomplete-category'>" + item.category + "</li>" );
                    currentCategory = item.category;
                }
                self._renderItemData(ul, item);
            }
        });
    },

    // Since jQuery UI v1.10.0, "item.autocomplete" key of data() is removed.
    //Instead, "ui-autocomplete-item" should be used.
    _renderItemData: function (ul, item) {
        return this._renderItem(ul, item).data('ui-autocomplete-item', item);
    },

    _renderItem: function (ul, item) {
        return $('<li>').append($('<a>').text(item.label)).appendTo(ul);
    }
});

// currently selected tab
var selectedTab;
$(function() {
    // admin/configuration.php includes this file twice (with and without ?v=).
    // A second set of tab handlers left the "More.." list empty and removed
    // tabs again on resize, so only the first copy sets up the page (2026-11-30).
    if (window.happaConfigurationTabsReady) {
        return;
    }
    window.happaConfigurationTabsReady = true;

    // start bootstrap
    var bootstrap = true;

    // dropdown menu when tabs overflow
    var dropDown = '';
    // init tabs
    var tabs = $("#tabs").tabs({
        beforeActivate: function(e, ui) {
            if (ui.newTab.children('a').attr('href') === '#tab-dropdown') {
                var container = ui.newTab.parent();

                if ($('#tabs-dropdown').length > 0) {
                    $('#tabs-dropdown').toggle();
                } else {
                    ui.newTab.append(dropDown);
                    container.removeClass('ui-tabs-active ui-state-active');

                    // show it and the positioning!
                    $('#tabs-dropdown').show().position({
                        of: ui.newTab,
                        my: 'right top',
                        at: 'right bottom',
                        offset: '0 ' + container.height()
                    });
                }

                return false;
            } else {
                $('#tabs-dropdown').hide().parent().removeClass('ui-tabs-active ui-state-active');
                $('.ui-tabs-panel').removeClass('ui-tabs-hide');
            }
            selectedTab = ui.newTab.children('a').attr('href');
        }
    });
    // tabs were getting overflow
    var hiddenTabs = {};
    var dropDownShown = false;
    var lastTabsWidth = 0;

    // init autocomplete
    var autocompleteSource = (typeof autocomplete_data !== 'undefined' && Array.isArray(autocomplete_data))
        ? autocomplete_data
        : [];

    function focusConfigurationField(query, value) {
        var field = value ? document.getElementsByName(value)[0] : null;
        var row;

        if (!field) {
            $('.config_label').each(function () {
                if (!field && $(this).text().toLocaleLowerCase().indexOf(query) !== -1) {
                    row = $(this).closest('.config_name');
                    field = row.find('input:not([type="hidden"]), select, textarea').first()[0];
                }
            });
        }

        if (!field) {
            return false;
        }

        row = row || $(field).closest('.config_name');
        $('.configuration-search-hit').removeClass('configuration-search-hit');
        row.addClass('configuration-search-hit');
        field.scrollIntoView({behavior: 'smooth', block: 'center'});
        window.setTimeout(function () {
            field.focus();
        }, 250);

        return true;
    }

    function openConfigurationItem(item) {
        var query = $.trim(item.label).toLocaleLowerCase();

        if (focusConfigurationField(query, item.value)) {
            $('#search-configuration').val(item.label);
            return false;
        }

        $('#search-configuration').val(item.label);
        $('#tab-id').val(item.tab_id);
        document.group.conf_group.value = item.group;
        document.group.subgroup.value = item.subgroup;

        if ($(document.group['search-configuration-cached']).length) {
            $(document.group['search-configuration-cached']).val(item.label);
            $(document.group['tab-id-cached']).val(item.tab_id);
        } else {
            $(document.group).append('<input type="hidden" name="search-configuration-cached" value="' + item.label + '">');
            $(document.group).append('<input type="hidden" name="tab-id-cached" value="' + item.tab_id + '">');
        }

        document.group.action = frmGroupAction + '?tab-' + item.tab_id + '#' + item.value;
        document.group.submit();

        return false;
    }

    $('#search-configuration').search_config({
        delay: 0,
        source: autocompleteSource,
        focus: function(event, ui) {
            $('#search-configuration').val(ui.item.label);

            return false;
        },
        select: function(event, ui) {
            return openConfigurationItem(ui.item);
        }
    });

    $('#search-configuration').on('keydown.configurationSearch', function (event) {
        var query;
        var match;

        if (event.key !== 'Enter' && event.keyCode !== 13) {
            return;
        }

        event.preventDefault();
        query = $.trim($(this).val()).toLocaleLowerCase();
        if (!query) {
            return;
        }

        $.each(autocompleteSource, function (index, item) {
            var label = item.label.toLocaleLowerCase();
            var value = item.value.toLocaleLowerCase();
            if (!match && (label === query || value === query)) {
                match = item;
            }
        });
        if (!match) {
            $.each(autocompleteSource, function (index, item) {
                if (!match && (item.label.toLocaleLowerCase().indexOf(query) !== -1 ||
                    item.value.toLocaleLowerCase().indexOf(query) !== -1)) {
                    match = item;
                }
            });
        }

        if (match) {
            openConfigurationItem(match);
        } else {
            focusConfigurationField(query, '');
        }
    });

    // init help tooltip
    var tooltipCachedPage = '';
    var tooltipHideDelay = 300;
    var tooltipHideTimer = null;
    var tooltipContainer = $(
        '<div id="tooltip-container">' +
//            '<div id="tootip-loading"><img src="'+ imgSpinner +'" />' + geeklog.lang.tooltip_loading + '</div>' +
            '<div id="tooltip-header"></div>' +
            '<div id="tooltip-content"></div>' +
            '<div id="tooltip-tip"></div>' +
        '</div>'
    );
    $('body').append(tooltipContainer);
    var tooltipContent = tooltipContainer.find('#tooltip-content');

    var configurationHelpHandlerV8 = function() {
        var pageLanguage = (document.documentElement.lang || navigator.language || 'ja').toLowerCase();
        var defaultDocLanguage = pageLanguage.indexOf('ja') === 0 ? 'japanese' : 'english';
        var defaultDocDir = window.location.protocol + '//' + window.location.host +
            '/docs/' + defaultDocLanguage + '/';
        var attrHref = (typeof glConfigDocUrl === 'string' && glConfigDocUrl) ?
            glConfigDocUrl : defaultDocDir + 'config.html';
        var configDocDir = (typeof glConfigDocDir === 'string' && glConfigDocDir) ?
            glConfigDocDir : defaultDocDir;
        var jqobj = $(this);

        var confVar = jqobj.attr('id');

        if ( tooltipHideTimer ) clearTimeout(tooltipHideTimer);

        var pos = jqobj.parent().offset();
        var tabs_pos = $('#tabs').offset();
        var height = jqobj.height();

        tooltipContainer.css({
            left: (tabs_pos.left + 8) + 'px',
            top: (pos.top + height + 5) + 'px',
            width: ($('#tabs').width() - 12) + 'px'
        });

        tooltipContent.html('<span class="tooltip-loading">Loading...</span>');
        tooltipContainer.show();

        $.ajax({
            url: attrHref,
            method: 'GET',
            dataType: 'text',
            cache: true
        }).done(function(data) {
            try {
                var htmlText = String(data);
                var rawRows = htmlText.match(/<tr\b[^>]*>[\s\S]*?<\/tr>/gi) || [];
                var rawTargetRow = '';
                var rawHeaderRow = '';
                var markerDouble = 'name="' + confVar + '"';
                var markerSingle = "name='" + confVar + "'";

                for (var rawIndex = 0; rawIndex < rawRows.length; rawIndex++) {
                    if (!rawHeaderRow && /<th\b/i.test(rawRows[rawIndex])) {
                        rawHeaderRow = rawRows[rawIndex];
                    }
                    if (!rawTargetRow &&
                        (rawRows[rawIndex].indexOf(markerDouble) !== -1 ||
                         rawRows[rawIndex].indexOf(markerSingle) !== -1)) {
                        rawTargetRow = rawRows[rawIndex];
                    }
                }

                var rawThs = rawHeaderRow.match(/<th\b[^>]*>[\s\S]*?<\/th>/gi) || [];
                var rawTds = rawTargetRow.match(/<td\b[^>]*>[\s\S]*?<\/td>/gi) || [];
                var unwrapCell = function(cellHtml) {
                    return cellHtml
                        .replace(/^<t[hd]\b[^>]*>/i, '')
                        .replace(/<\/t[hd]>$/i, '');
                };

                if (rawThs.length >= 3 && rawTds.length >= 3) {
                    var rawDesc = unwrapCell(rawTds[2]);
                    rawDesc = rawDesc.replace('<a href="spamx.html"', '<a href="' + attrHref.substr(0, attrHref.lastIndexOf('/')) + '/spamx.html" target="_blank"');
                    rawDesc = rawDesc.replace(/<a href="#([^"]+)">/g, '<a href="' + attrHref + '#$1" target="_blank">');
                    rawDesc = rawDesc.replace('<a href="config.html#desc_structured_data_type_default">', '<a href="' + configDocDir + 'config.html#desc_structured_data_type_default" target="_blank">');

                    var rawVariable = unwrapCell(rawTds[0]).replace(
                        /<a\b([^>]*?)name=(['"])\s*[^'"]+\2([^>]*)>/i,
                        '<a$1name="' + confVar + '"$3 href="' + attrHref + '#' + confVar + '" target="help">'
                    );

                    tooltipContent.html(
                        '<div class="tooltip-block"><div class="tooltip-title">' + unwrapCell(rawThs[0]) + '</div>' +
                        '<div id="tooltip-variable" class="tooltip-doc">'        + rawVariable + '</div></div>' +
                        '<div class="tooltip-block"><div class="tooltip-title">' + unwrapCell(rawThs[1]) + '</div>' +
                        '<div id="tooltip-default" class="tooltip-doc">'         + unwrapCell(rawTds[1]) + '</div></div>' +
                        '<div class="tooltip-block"><div class="tooltip-title">' + unwrapCell(rawThs[2]) + '</div>' +
                        '<div id="tooltip-description" class="tooltip-doc">'     + rawDesc + '</div></div>' +
                        '<a href="javascript:void(0);" id="tooltip-close">X</a>'
                    );
                    return;
                }

                // Geeklog's help documents are complete HTML documents containing
                // table rows. Parse the response as detached HTML so this also works
                // on older Edge/WebView implementations used by the admin screen.
                var parsedNodes = $.parseHTML(String(data), document, false) || [];
                var helpRoot = $('<div></div>').append(parsedNodes);
                var anchor = helpRoot.find('a[name="' + confVar + '"]').first();
                var row = anchor.closest('tr');
                var table = row.closest('table');
                var ths = table.find('tr').first().find('th');
                var tds = row.children('td');

                // Some browser/jQuery combinations discard parts of a complete
                // HTML document when it is parsed as a detached fragment. Fall
                // back to extracting the matching table row from the raw text.
                if (!anchor.length || ths.length < 3 || tds.length < 3) {
                    var rows = htmlText.match(/<tr\b[^>]*>[\s\S]*?<\/tr>/gi) || [];
                    var targetRowHtml = '';
                    var headerRowHtml = '';
                    var confMarkerDouble = 'name="' + confVar + '"';
                    var confMarkerSingle = "name='" + confVar + "'";

                    $.each(rows, function(index, rowHtml) {
                        if (!headerRowHtml && /<th\b/i.test(rowHtml)) {
                            headerRowHtml = rowHtml;
                        }
                        if (!targetRowHtml &&
                            (rowHtml.indexOf(confMarkerDouble) !== -1 ||
                             rowHtml.indexOf(confMarkerSingle) !== -1)) {
                            targetRowHtml = rowHtml;
                        }
                    });

                    if (targetRowHtml && headerRowHtml) {
                        var fallbackTable = $('<table><tbody>' + headerRowHtml + targetRowHtml + '</tbody></table>');
                        ths = fallbackTable.find('tr').first().children('th');
                        row = fallbackTable.find('tr').last();
                        tds = row.children('td');
                        anchor = row.find('a[name="' + confVar + '"]').first();
                    }
                }

                if (anchor.length && ths.length >= 3 && tds.length >= 3) {
                    var desc = tds.eq(2).html() || '';

                // Changes URI fragment into an absolite URI + fragment
                desc = desc.replace('<a href="spamx.html"', '<a href="' + attrHref.substr(0, attrHref.lastIndexOf('/')) + '/spamx.html" target="_blank"');
                desc = desc.replace('<a href="#url-rewrite">', '<a href="' + attrHref + '#url-rewrite" target="_blank">');
                desc = desc.replace('<a href="#url-routing">', '<a href="' + attrHref + '#url-routing" target="_blank">');
                desc = desc.replace('<a href="#date_formats">', '<a href="' + attrHref + '#date_formats" target="_blank">');
                desc = desc.replace('<a href="#Localization">', '<a href="' + attrHref + '#Localization" target="_blank">');
                desc = desc.replace('<a href="#desc_structured_data_type_default">', '<a href="' + attrHref + '#desc_structured_data_type_default" target="_blank">');
                desc = desc.replace('<a href="#desc_advanced_editor">', '<a href="' + attrHref + '#desc_advanced_editor" target="_blank">');
                desc = desc.replace('<a href="#desc_url_routing">', '<a href="' + attrHref + '#desc_url_routing" target="_blank">');
                desc = desc.replace('<a href="#sfs">', '<a href="' + attrHref + '#sfs" target="_blank">');
                desc = desc.replace('<a href="#akismet">', '<a href="' + attrHref + '#akismet" target="_blank">');
                desc = desc.replace('<a href="#php">', '<a href="' + attrHref + '#php" target="_blank">');
                desc = desc.replace('<a href="config.html#desc_structured_data_type_default">', '<a href="' + configDocDir + 'config.html#desc_structured_data_type_default" target="_blank">');

                    anchor.attr('href', attrHref + '#' + confVar);
                    anchor.attr('target', 'help');
                    tooltipContent.html(
                        '<div class="tooltip-block"><div class="tooltip-title">' + ths.eq(0).html() + '</div>' +
                        '<div id="tooltip-variable" class="tooltip-doc">'        + tds.eq(0).html() + '</div></div>' +
                        '<div class="tooltip-block"><div class="tooltip-title">' + ths.eq(1).html() + '</div>' +
                        '<div id="tooltip-default" class="tooltip-doc">'         + tds.eq(1).html() + '</div></div>' +
                        '<div class="tooltip-block"><div class="tooltip-title">' + ths.eq(2).html() + '</div>' +
                        '<div id="tooltip-description" class="tooltip-doc">'     + desc + '</div></div>' +
                        '<a href="javascript:void(0);" id="tooltip-close">X</a>'
                    );
                } else {
                    tooltipContent.html(
                        '<span>' + geeklog.lang.tooltip_not_found +
                        ' [diag-v7: conf=' + confVar + ', rows=' + rawRows.length +
                        ', target=' + (rawTargetRow ? 'yes' : 'no') +
                        ', url=' + attrHref + ']</span>'
                    );
                }
            } catch (error) {
                tooltipContent.html(
                    '<span>' + geeklog.lang.tooltip_not_found +
                    ' [diag-v7: error=' + (error && error.message ? error.message : String(error)) +
                    ', conf=' + confVar + ', url=' + attrHref + ']</span>'
                );
            }
        }).fail(function(xhr, status, error) {
            tooltipContent.html(
                '<span>' + geeklog.lang.tooltip_not_found +
                ' [diag-v7: request=' + status + ', http=' + (xhr ? xhr.status : '') +
                ', error=' + (error || '') + ', url=' + attrHref + ']</span>'
            );
        });
    };

    $(document).on(
        'mouseover.configurationHelpV8 touchend.configurationHelpV8',
        '.tooltip',
        configurationHelpHandlerV8
    );

    // This file is loaded directly before Geeklog's cached footer bundle.  The
    // old bundle may register the obsolete handler afterwards, so replace all
    // tooltip handlers once the current JavaScript turn has completed.
    window.setTimeout(function () {
        $('#tooltip-container').not(tooltipContainer).remove();
        $(document).off('mouseover touchend', '.tooltip');
        $(document).on(
            'mouseover.configurationHelpV8 touchend.configurationHelpV8',
            '.tooltip',
            configurationHelpHandlerV8
        );
    }, 0);
    $(document).on('mouseout', '.tooltip', function() {
        if ( tooltipHideTimer ) clearTimeout(tooltipHideTimer);

        tooltipHideTimer = setTimeout(function() {
            tooltipContainer.hide();
        }, tooltipHideDelay);
    });
    $('#tooltip-container').mouseover(function() {
        if ( tooltipHideTimer ) clearTimeout(tooltipHideTimer);
    });
    $('#tooltip-container').mouseout(function() {
        if ( tooltipHideTimer ) clearTimeout(tooltipHideTimer);

        tooltipHideTimer = setTimeout(function() {
            tooltipContainer.hide();
        }, tooltipHideDelay);
    });
    $(document).on('click touchout', '#tooltip-close', function() {
        if ( tooltipHideTimer ) clearTimeout(tooltipHideTimer);
        tooltipContainer.hide();
    });

    // check overflow on resize
    $(window).resize(function() {
        tabsOverflowHandler();
    });

    // click event handler
    $(document.body).click(function(e) {
        var target = $(e.target);
        var targetParent = target.parent();

        if ($('#tabs-dropdown').length > 0) {
            if ((target.attr('class') === 'ui-tabs-anchor') && (target.attr('href') !== '#tab-dropdown')) {
                var idx = tabs.tabs('option', 'active');
                var dummy = idx + ((idx == 0) ? 1 : -1); // dummy is any value not idx
                tabs.tabs("option", "active", dummy);
                tabs.tabs("option", "active", idx);

                $("#tabs-dropdown > li").each(function() {
                    var href = $('a', this).attr('href');
                    $(href).addClass('ui-tabs-hide');
                });
                return false;
            }

            if ( target.is('a') && (target.attr('href') === '#tab-dropdown')) {
//                $('#tabs-dropdown').toggle();
                e.preventDefault();
                return false;
            }

            if ((target.attr('id') === 'tabs-dropdown') ||
                    (targetParent.attr('id') === 'tabs-dropdown') ||
                    (targetParent.parent().attr('id') === 'tabs-dropdown' )) {
                return dropDownHandler(e);
            }
        }

        $('#tabs-dropdown').hide();
        $('.config_name', tabs).removeClass('active-config');

        if ( target.is('input') || target.is('select') || target.is('textarea') ) {
            var tr = $(target, tabs).parent();

            // save changes
            if ( target.attr('id') == 'save_changes' || target.attr('id') == 'form_reset' ) {
                document.subgroup.action = frmGroupAction + '?' + selectedTab.substr(1);
            }

            // change class of currently active row
            if ( tr.hasClass('config_name') ) tr.addClass('active-config');
        }

        // select config from message box
        if ( target.hasClass('select_config') ) {
            for (key in autocomplete_data ) {
                if ( autocomplete_data[key].value == target.text() &&
                     autocomplete_data[key].group == target.attr('group') &&
                     autocomplete_data[key].subgroup == target.attr('subgroup'))
                {
                    selectTab( '#tab-' + autocomplete_data[key].tab_id, target.attr('href') );
                    if ( selectedTab === undefined ) {
                        var idx = tabs.tabs('option', 'selected');
                        selectedTab = $("#tabs > ul > li:eq(" + idx + ") a").attr('href');
                    }
                    break;
                }
            }
        }

        // unset action
        if ( target.hasClass('unset_param') ) {
            unset(target, target.attr('href').substr(1) );

            e.preventDefault();
            return false;
        }

        // restore action
        if ( target.hasClass('restore_param') ) {
            restore(target, target.attr('href').substr(1) );

            e.preventDefault();
            return false;
        }
    });

    // dropdown click
    $(document).on('click', '#tabs-dropdown', function(e) {
        dropDownHandler(e);
    });

    function dropDownHandler(e) {
        var target = $(e.target);

        if ( target.is('a') || target.is('li')  ) {
            selectTabInHiddenTabs( target.attr('href') );
        }

        return false;
    }

    /**
     * Select tab by href
     */
    function selectTab(href, conf) {
        var foundInTabs = false;

        // first search in ordinary tabs
        $("#tabs > ul > li").each(function(idx) {
            var a = $('a', this);

            if (a.attr('href') == href) {
                tabs.tabs('option', 'active', idx);
                if ( conf ) {
                    selectConf(conf);
                }
                selectedTab = href;
                foundInTabs = true;

                return true;
            }
        });

        // maybe in hiddenTabs
        if ( !foundInTabs ) {
            for (htab in hiddenTabs) {
                if ( htab == href ) {
                    selectTabInHiddenTabs(htab);
                    if ( conf ) {
                        selectConf(conf);
                    }
                    foundInTabs = true;
                }
            }
        }

        return foundInTabs
    }

    /**
     * Select tab that reside in drop down by href
     */
    function selectTabInHiddenTabs(href) {
        $('.ui-tabs-nav li.ui-state-default').each(function() {
            $(this).removeClass('ui-state-active ui-tabs-active');
//            $(this).attr('aria-selected', false);
//            $(this).attr('tabindex', -1);
        });
        $('.ui-tabs-panel', tabs).addClass('ui-tabs-hide');
        href = href.substring(href.lastIndexOf('#'));
        $( href ).removeClass('ui-tabs-hide');
        $(href).show();
        selectedTab = href;
    }

    function getSelectedConf() {
        var tab = '#' + window.location.search.substr(1);
        var conf = window.location.hash;

        selectTab(tab, conf);
        if ( selectedTab === undefined ) {
            var idx = tabs.tabs('option', 'active');
            selectedTab = $("#tabs > ul > li:eq(" + idx + ") a").attr('href');
        }
    }

    function selectConf(confName) {
        var conf = $("input[name='" + confName.substr(1) + "[nameholder]" + "']").parent();

        conf.addClass('active-config');
    }

    function tabsOverflowHandler() {
        var total = getTotalTabsWidth();

        //$('#tabs-dropdown').hide();
        if ( total.overflowAt !== null ) {
            createDropDownTab(total.overflowAt, total.width);
            lastTabsWidth = tabs.width();
        } else if ( !bootstrap && (tabs.width() > lastTabsWidth) ) {
            var hidden_exists = false;
            for (var k in hiddenTabs) {hidden_exists = true; break;}
            if ( hidden_exists ) {
                reinitDropDownTab();
                lastTabsWidth = tabs.width();
                tabsOverflowHandler();
            }
        }

        // select the selected tab
        if ( selectedTab ) {
            selectTab( selectedTab, false );
        }
    }

    function getTotalTabsWidth() {
        var totalWidth = 10;
        var tabsWidth = tabs.width();
        var overflowAt = null;

        $("#tabs > ul > li").each(function(idx) {
            totalWidth += ($(this).width() + 5);

            if (totalWidth >= tabsWidth && overflowAt === null) {
                overflowAt = idx;
            }
        });

        return {'width': totalWidth, 'overflowAt': overflowAt};
    }

    function createDropDownTab(idxAfter, totalWidth) {
        var tabsLength = geeklog.admin.configuration.getTabLength(tabs);

        dropDown = '';
        if ( idxAfter > 0 ) {
            idxAfter -= 1;

            // remove tabs after the dropdown
            for ( var i = tabsLength-1; i >= idxAfter; i-- ) {
                var currenTab = geeklog.admin.configuration.getTabItems(tabs).eq(i).children('a');

                if ( currenTab.length ) {
                    var currenTabHref = currenTab.attr('href');

                    // when there's a dropdown
                    if ( currenTabHref == '#tab-dropdown' ) {
                        geeklog.admin.configuration.removeTab(tabs, i);
                    } else {
                        var currenTabContent = $( currenTabHref );

                        hiddenTabs[currenTabHref] = {
                            'tab_title': currenTab.text(),
                            'tab_content': currenTabContent.html()
                        };

                        geeklog.admin.configuration.removeTab(tabs, i);
                    }
                }
            }

            if ( $('a[href="#tab-dropdown"]', tabs).length ) {
                geeklog.admin.configuration.removeTab(tabs, geeklog.admin.configuration.getTabLength(tabs) - 1);
            }

            $.each(hiddenTabsInPanelOrder(), function (index, tab) {
                dropDown += '<li><a href="' + tab + '">' +
                            hiddenTabs[tab]['tab_title'] + '</a></li>';

                var tabs_content = '<div id="' + tab.substr(1) + '" ' +
                                   'class="ui-tabs-panel ui-widget-content ' +
                                   'ui-corner-bottom ui-tabs-hide">' +
                                   hiddenTabs[tab]['tab_content'] +
                                   '</div>';

                // append the tab if not exists
                if ( !$(tab).length ) {
                    tabs.append( tabs_content );
                }
            });

            if ( dropDown.length ) {
                dropDown = '<ul id="tabs-dropdown" class="ui-widget-content">' +
                            dropDown + '</ul>';
            }
        }

        dropDownShown = true;
        geeklog.admin.configuration.addTab(tabs, '#tab-dropdown', geeklog.lang.tabs_more, idxAfter);
        dropDownTabIdx  = idxAfter;
    }

    // Hidden tabs in the order of their panels, which is the original tab order.
    function hiddenTabsInPanelOrder() {
        var ordered = [];

        tabs.children('div[id]').each(function () {
            var href = '#' + this.id;

            if ( hiddenTabs.hasOwnProperty(href) ) {
                ordered.push(href);
            }
        });
        for ( var href in hiddenTabs ) {
            if ( $.inArray(href, ordered) === -1 ) {
                ordered.push(href);
            }
        }

        return ordered;
    }

    function reinitDropDownTab() {
        if ( dropDownShown ) {
            geeklog.admin.configuration.getTabItems(tabs).has('a[href="#tab-dropdown"]').remove();
            tabs.tabs('refresh');
            dropDownShown = false;
        }

        // The panels stay in the page while their tabs are hidden, so the tabs
        // are added back at the end in their original order; the panel content
        // (with any unsaved input) is kept.
        $.each(hiddenTabsInPanelOrder(), function (index, tab) {
            geeklog.admin.configuration.addTab(tabs, tab, hiddenTabs[tab]['tab_title'],
                geeklog.admin.configuration.getTabLength(tabs));
        });
        hiddenTabs = {}
    }

    function restore(el, param){
        document.group.subgroup.value = document.subgroup.sub_group.value;
        action = document.createElement("INPUT");
        action.setAttribute("value", "restore");
        action.setAttribute("name", "set_action");
        action.setAttribute("type", "hidden");

        namev = document.createElement("INPUT");
        namev.setAttribute("value", param);
        namev.setAttribute("type", "hidden");
        namev.setAttribute("name", "name");

        tab = document.createElement("INPUT");
        tab.setAttribute("value", selectedTab.substr(5));
        tab.setAttribute("type", "hidden");
        tab.setAttribute("name", "tab");

        document.group.appendChild(tab);
        document.group.appendChild(namev);
        document.group.appendChild(action);
        document.group.action = frmGroupAction + '?' + selectedTab.substr(1) + '#' + param;
        document.group.submit();
    }

    function unset(el, param){
        document.group.subgroup.value = document.subgroup.sub_group.value;
        action = document.createElement("INPUT");
        action.setAttribute("value", "unset");
        action.setAttribute("name", "set_action");
        action.setAttribute("type", "hidden");

        namev = document.createElement("INPUT");
        namev.setAttribute("value", param);
        namev.setAttribute("type", "hidden");
        namev.setAttribute("name", "name");

        tab = document.createElement("INPUT");
        tab.setAttribute("value", selectedTab.substr(5));
        tab.setAttribute("type", "hidden");
        tab.setAttribute("name", "tab");

        // get tr id
        /*
        var tr = $(this).parent().parent();
        var id = '';
        if ( tr.is('tr') ) id = '#' + tr.attr('id');
        */
        document.group.appendChild(tab);
        document.group.appendChild(namev);
        document.group.appendChild(action);
        document.group.action = frmGroupAction + '?' + selectedTab.substr(1) + '#' + param;
        document.group.submit();
    }

    // initialize selected tab
    selectedTab = $("#tabs > ul > li:eq(0) a").attr('href');

    // runs overflow handler once in bootstrap
    tabsOverflowHandler();

    // get selected tab and config if passed on url
    getSelectedConf();

    // end bootstrap
    bootstrap = false;
});

/**
 * functions to handle element
 */
function handleAdd(self, arr_type, arr_name) {
    var index = "#numeric#"; // numeric index
    if (arr_type.charAt(0) == "*") {
        index = $(self).next("input").val(); // named index
        index = index.replace(/^\s+|\s+$/g, ""); // trim space
        if (index == "") return;
    }
    arr_type = arr_type.substring(1);
    var char = arr_type.charAt(0);
    if (char == "*" || char == "%") {
        add_array(arr_name, index, arr_type);
    } else {
        add_element(arr_name, index, arr_type);
    }
}

function add_array(arr_name, index, arr_type) {
    var new_obj = cloneSkeleton(arr_name);
    new_obj.children("div:first").text(index);
    new_id = "arr_" + arr_name + "_" + index;
    sub_id = arr_name + "[" + index + "]";
    new_obj.children("input.toggle_hidden")
           .attr("onclick", "toggleHidden('" + new_id + "', this);");
    new_obj.children("input[type='hidden']")
           .attr("name", sub_id + "[nameholder]");
    new_obj.children("div.named_config_list")
           .attr("id", new_id);

    var sub1_obj = new_obj.children("div.named_config_list")
                          .children("div.config_name");
    sub1_obj.children("input[name='" + arr_name + "[placeholder][placeholder][nameholder]']")
            .attr("name", sub_id + "[placeholder][nameholder]");
    sub1_obj.children("input[name='" + arr_name + "[placeholder][placeholder]']")
            .attr("name", sub_id + "[placeholder]");

    var sub2_obj = new_obj.children("div.named_config_list")
                          .children("div#add_" + arr_name + "_" + "placeholder");
    sub2_obj.attr("id", "add_" + arr_name + "_" + index);
    sub2_obj.children("input.add_ele_input")
            .attr("onclick", "handleAdd(this, '" + arr_type + "', '" + sub_id + "')");
}

function add_element(arr_name, index, arr_type) {
    var default_value = (arr_type == "text") ? '' : '1';
    if (index == "#numeric#") {
        var new_obj = cloneSkeleton(arr_name);
        if (arr_type != "select") {
            new_obj.children(".opt").attr("value", default_value);
        }
        reindexNumericIndex(arr_name);
    } else {
        arr_id_name = arr_name;
        arr_id_name = arr_id_name.replace("[", "_").replace("]", "");
        var new_obj = cloneSkeleton(arr_id_name);
        new_obj.children("div:first").text(index);
        new_obj.children("input[type='hidden']").attr("name", arr_name + "[" + index + "]" + "[nameholder]");
        new_obj.children(".opt").attr("name", arr_name + "[" + index + "]");
        new_obj.children(".opt").attr("value", default_value);
    }
}

function cloneSkeleton(arr_name) {
    return $("#arr_" + arr_name + " div:first")
            .clone(true)
            .insertBefore("#add_" + arr_name)
            .removeAttr("style"); // remove an attribute: style="display:none;"
}

function reindexNumericIndex(arr_name) {
    var elements = $("#arr_" + arr_name + " div.config_name");
    var length = elements.length;
    elements.each(function() {
        var element = $(this);
        var i = element.index();
        // skip "Add Element" button element and "placeholder" element
        if (i > 0 && i < length - 1) {
            i--;
            element.children("div:first").text(i);
            element.children(".opt").attr("name", arr_name + "[" + i + "]");
        }
    });
}

function gl_cfg_remove(self) {
    var element_div = self.parentNode;
    var elements_div = element_div.parentNode;
    var elements_obj = $(elements_div);
    $(element_div).remove();

    // reindex numerical lists
    if (elements_obj.attr("class") == "numerical_config_list") {
        var arr_name = elements_obj.attr("id");
        arr_name = arr_name.replace(/^arr_/, "");
        reindexNumericIndex(arr_name);
    }
}

function toggleHidden(id, button) {
    $("#" + id).toggle(button.value == '+');
    button.value = (button.value != '+' ? '+' : '-');
}

function open_group(group_var) {
    document.group.conf_group.value = group_var;
    document.group.submit();
}

function open_subgroup(group_var,sg_var) {
    document.group.conf_group.value = group_var;
    document.group.subgroup.value = sg_var;
    document.group.submit();
}
