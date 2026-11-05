'use strict';

const toggle = document.querySelector('.site-menu-toggle');
const nav = document.querySelector('#site-main-nav');
if (toggle && nav) {
    const header = toggle.closest('.site-header');
    const setOpen = (open) => {
        toggle.setAttribute('aria-expanded', String(open));
        header.classList.toggle('menu-open', open);
    };
    toggle.hidden = false;
    header.classList.add('menu-enhanced');
    toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
    header.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
            setOpen(false);
            toggle.focus();
        }
    });
}

const topics = document.querySelector('.faq-nav');
if (topics) {
    const links = Array.from(topics.querySelectorAll('a'));
    const panels = links.map(link => document.getElementById(link.hash.slice(1)));
    if (panels.every(Boolean)) {
        topics.setAttribute('role', 'tablist');
        const select = (index) => {
            links.forEach((link, i) => {
                link.setAttribute('aria-selected', String(i === index));
                link.tabIndex = i === index ? 0 : -1;
                panels[i].hidden = i !== index;
            });
        };
        links.forEach((link, index) => {
            link.id = `faq-tab-${index}`;
            link.setAttribute('role', 'tab');
            link.setAttribute('aria-controls', panels[index].id);
            panels[index].setAttribute('role', 'tabpanel');
            panels[index].setAttribute('aria-labelledby', link.id);
            link.addEventListener('click', event => {
                event.preventDefault();
                select(index);
                history.replaceState(null, '', link.hash);
            });
            link.addEventListener('keydown', event => {
                const next = event.key === 'ArrowLeft' ? (index + 1) % links.length
                    : event.key === 'ArrowRight' ? (index - 1 + links.length) % links.length
                    : event.key === 'Home' ? 0 : event.key === 'End' ? links.length - 1 : -1;
                if (next < 0) return;
                event.preventDefault();
                links[next].focus();
                links[next].click();
            });
        });
        select(Math.max(0, links.findIndex(link => link.hash === location.hash)));
    }
}
