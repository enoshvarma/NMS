/*
 * Ahuva NMS menu layouts (browser side). Runs right after the menu, before the page content, so
 * nothing jumps: marks the menu of the current page, builds the list of pages of that section
 * (tabs, third row or folding panel, depending on the theme), and keeps side menus on screen.
 */
(function () {
    'use strict';

    var root = document.documentElement;
    var nav = document.querySelector('nav.navbar');
    var main = nav && nav.querySelector('#navHeaderCollapse > ul.navbar-nav:not(.navbar-right)');
    var section = document.getElementById('ahuva-section');
    var toggle = document.getElementById('ahuva-panel-toggle');
    if (!nav || !main) {
        return;
    }

    function children(element, selector) {
        return Array.prototype.filter.call(element.children, function (child) {
            return child.matches(selector);
        });
    }

    function label(link) {
        return (link.textContent || '').replace(/\s+/g, ' ').trim();
    }

    // how well a menu link matches the page we are on
    function score(href) {
        if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) {
            return 0;
        }
        var url;
        try {
            url = new URL(href, window.location.href);
        } catch (e) {
            return 0;
        }
        if (url.origin !== window.location.origin) {
            return 0;
        }
        var here = window.location.pathname.replace(/\/+$/, '') || '/';
        var path = url.pathname.replace(/\/+$/, '') || '/';
        if (path === here && url.search === window.location.search) {
            return 3000 + path.length;
        }
        if (path === here) {
            return 2000 + path.length;
        }
        if (path !== '/' && here.indexOf(path + '/') === 0) {
            return path.length;
        }
        return 0;
    }

    var tops = children(main, 'li');
    var best = null;
    var bestScore = 0;

    tops.forEach(function (li) {
        var link = children(li, 'a')[0];
        var menu = children(li, '.dropdown-menu')[0];
        if (link && menu && label(link)) {
            menu.setAttribute('data-label', label(link)); // name shown on top of the flyout
        }
        Array.prototype.forEach.call(li.querySelectorAll('a[href]'), function (a) {
            var s = score(a.getAttribute('href'));
            if (s > bestScore) {
                bestScore = s;
                best = {li: li, link: a};
            }
        });
    });

    var brand = nav.querySelector('.navbar-brand');
    if (!best && brand && score(brand.getAttribute('href')) >= 2000 && tops[0]) {
        best = {li: tops[0], link: null}; // the home page belongs to the first menu
    }

    if (best) {
        best.li.classList.add('ahuva-current');
        if (best.link) {
            best.link.setAttribute('aria-current', 'page');
        }
    }

    // ---- the pages of the current section ----
    function buildSection() {
        if (!section) {
            return;
        }
        section.textContent = '';
        var menu = best && children(best.li, '.dropdown-menu')[0];
        var items = [];
        if (menu) {
            children(menu, 'li').forEach(function (li) {
                if (li.classList.contains('divider') || li.classList.contains('dropdown-header')) {
                    return;
                }
                var a = children(li, 'a')[0];
                var href = a && a.getAttribute('href');
                if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0 || !label(a)) {
                    return;
                }
                items.push({a: a, current: !!(best.link && (a === best.link || li.contains(best.link)))});
            });
        }

        if (!items.length) {
            root.setAttribute('data-section', 'empty');
            return;
        }
        root.removeAttribute('data-section');

        var title = document.createElement('span');
        title.className = 'ahuva-section-title';
        title.textContent = menu.getAttribute('data-label') || '';
        section.appendChild(title);

        items.forEach(function (item) {
            var link = document.createElement('a');
            link.href = item.a.href;
            var icon = item.a.querySelector('i');
            if (icon) {
                var i = document.createElement('i');
                i.className = icon.className.replace(/\bfa-lg\b/, '');
                i.setAttribute('aria-hidden', 'true');
                link.appendChild(i);
            }
            link.appendChild(document.createTextNode(label(item.a)));
            if (item.current) {
                link.setAttribute('aria-current', 'page');
            }
            section.appendChild(link);
        });
    }

    buildSection();

    // ---- folding panel ----
    function panelState() {
        var saved = null;
        try {
            saved = window.localStorage.getItem('ahuva-panel');
        } catch (e) {
            saved = null;
        }
        return saved || (window.innerWidth >= 1440 ? 'open' : 'folded');
    }

    function setPanel(state, remember) {
        root.setAttribute('data-panel', state);
        if (toggle) {
            toggle.setAttribute('aria-expanded', state === 'open' ? 'true' : 'false');
        }
        if (remember) {
            try {
                window.localStorage.setItem('ahuva-panel', state);
            } catch (e) {
                // private mode: the choice lasts for this page only
            }
        }
    }

    setPanel(panelState(), false);
    if (toggle) {
        toggle.addEventListener('click', function () {
            setPanel(root.getAttribute('data-panel') === 'open' ? 'folded' : 'open', true);
        });
    }

    // ---- search buttons (tool rail, phone bar) ----
    Array.prototype.forEach.call(document.querySelectorAll('[data-ahuva-search]'), function (button) {
        button.addEventListener('click', function () {
            var input = document.querySelector('.global-search input');
            if (input) {
                window.scrollTo(0, 0);
                input.focus();
                input.select();
            }
        });
    });

    // mark the current page in the tool rail and the phone bar
    Array.prototype.forEach.call(document.querySelectorAll('.ahuva-toolrail a, .ahuva-bottombar a'), function (a) {
        if (score(a.getAttribute('href')) >= 2000) {
            a.classList.add('ahuva-current');
            a.setAttribute('aria-current', 'page');
        }
    });

    // ---- keep side-menu flyouts on screen ----
    function sideMenu() {
        return window.getComputedStyle(main).position === 'fixed';
    }

    function place(li) {
        var menu = children(li, '.dropdown-menu')[0];
        if (!menu) {
            return;
        }
        menu.style.top = '';
        menu.style.maxHeight = '';
        if (!sideMenu()) {
            return;
        }
        window.requestAnimationFrame(function () {
            var rect = menu.getBoundingClientRect();
            if (!rect.height) {
                return;
            }
            var room = window.innerHeight - 8;
            if (rect.height > room - 8) {
                menu.style.maxHeight = (room - 8) + 'px';
                menu.style.overflowY = 'auto';
                rect = menu.getBoundingClientRect();
            }
            if (rect.bottom > room) {
                menu.style.top = Math.round(room - rect.bottom) + 'px';
            }
        });
    }

    tops.forEach(function (li) {
        li.addEventListener('mouseenter', function () { place(li); });
        li.addEventListener('focusin', function () { place(li); });
        li.addEventListener('click', function () { place(li); });
    });

    // ---- height of the top menu, for the folding panel ----
    function measure() {
        root.style.setProperty('--nav-bottom', Math.round(nav.getBoundingClientRect().height) + 'px');
    }

    measure();
    window.addEventListener('resize', measure);
    window.addEventListener('load', measure);

    // a theme change can change the layout: measure again and forget flyout positions
    document.addEventListener('ahuva:themechange', function () {
        tops.forEach(function (li) {
            var menu = children(li, '.dropdown-menu')[0];
            if (menu) {
                menu.style.top = '';
                menu.style.maxHeight = '';
                menu.style.overflowY = '';
            }
        });
        window.requestAnimationFrame(measure);
    });
})();
