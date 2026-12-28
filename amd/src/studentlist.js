
export const CSS = {
    EXPANDED: 'expanded',
    COLLAPSED: 'collapsed',
    ICON_EXPANDED: 'fa-chevron-down',
    ICON_COLLAPSED: 'fa-chevron-right',
};

// Labels for the toggle button, populated by init().
let labels = {
    expand: '',
    collapse: '',
};

export const setState = (id, expanded) => {
    const toggle = document.getElementById(id);
    const content = document.getElementById('list' + id);
    if (!toggle || !content) {
        return;
    }
    const image = toggle.querySelector('img');
    const icon = toggle.querySelector('i');
    const label = expanded ? labels.collapse : labels.expand;
    if (expanded) {
        content.classList.remove(CSS.COLLAPSED);
        content.classList.add(CSS.EXPANDED);
        toggle.setAttribute('aria-expanded', 'true');
        if (image) {
            image.src = M.util.image_url('t/expanded');
        }
        if (icon) {
            icon.classList.remove(CSS.ICON_COLLAPSED);
            icon.classList.add(CSS.ICON_EXPANDED);
        }
    } else {
        content.classList.remove(CSS.EXPANDED);
        content.classList.add(CSS.COLLAPSED);
        toggle.setAttribute('aria-expanded', 'false');
        if (image) {
            image.src = M.util.image_url('t/collapsed');
        }
        if (icon) {
            icon.classList.remove(CSS.ICON_EXPANDED);
            icon.classList.add(CSS.ICON_COLLAPSED);
        }
    }
    // Keep the accessible labels in sync with the current state.
    if (label) {
        toggle.setAttribute('title', label);
        if (image) {
            image.setAttribute('title', label);
            image.setAttribute('alt', label);
        }
        if (icon) {
            icon.setAttribute('title', label);
            icon.setAttribute('aria-label', label);
        }
    }
};

export const toggleState = (id) => {
    const content = document.getElementById('list' + id);
    if (!content) {
        return;
    }
    const isVisible = content.classList.contains(CSS.EXPANDED);
    setState(id, !isVisible);
};

export const init = (toggleid, expanded, expandlabel, collapselabel) => {
    const toggle = document.getElementById(toggleid);
    const content = document.getElementById('list' + toggleid);
    if (!toggle || !content) {
        return;
    }
    labels = {
        expand: expandlabel || '',
        collapse: collapselabel || '',
    };
    setState(toggleid, expanded);
    toggle.addEventListener('click', () => {
        toggleState(toggleid);
    });
};
