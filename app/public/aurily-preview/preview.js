const story = document.querySelector('[data-story]');

if (story) {
    const pin = story.querySelector('[data-story-pin]');
    const stage = story.querySelector('[data-scene-stage]');
    const sceneName = story.querySelector('[data-scene-name]');
    const links = [...story.querySelectorAll('[data-scene-nav] a')];
    const steps = [...story.querySelectorAll('[data-story-step]')];
    const scenes = steps.map(step => step.querySelector('[data-scene]'));
    const allowImmersion = matchMedia('(min-height: 580px) and (prefers-reduced-motion: no-preference)');
    const narrow = matchMedia('(max-width: 760px)');
    let nextFrame = 0;
    let currentIndex = -1;

    function updateStory() {
        nextFrame = 0;

        const pinHeight = pin.offsetHeight;
        const readingLine = narrow.matches
            ? pinHeight + (window.innerHeight - pinHeight) * .28
            : window.innerHeight * .5;
        const centers = steps.map(step => {
            const { top, height } = step.getBoundingClientRect();
            return top + height / 2;
        });
        const nextIndex = centers.findIndex(center => center > readingLine);
        const lastIndex = steps.length - 1;
        let position = lastIndex;

        if (nextIndex === 0) {
            position = 0;
        } else if (nextIndex > 0) {
            const start = centers[nextIndex - 1];
            position = nextIndex - 1 + (readingLine - start) / (centers[nextIndex] - start);
        }

        const activeIndex = Math.round(position);
        const activeScene = scenes[activeIndex];
        const scenePosition = position - activeIndex;
        pin.style.setProperty('--story-progress', (position / lastIndex).toFixed(3));
        activeScene.style.setProperty('--scene-shift', `${-scenePosition * 16}px`);

        if (activeIndex !== currentIndex) {
            activeScene.style.setProperty('--scene-enter', activeIndex >= currentIndex ? '14px' : '-14px');
            currentIndex = activeIndex;
            const activeStep = steps[activeIndex];
            sceneName.textContent = activeStep.dataset.storyLabel;

            for (const link of links) {
                if (link.hash === `#${activeStep.dataset.storyNav}`) {
                    link.setAttribute('aria-current', 'step');
                } else {
                    link.removeAttribute('aria-current');
                }
            }
            for (const [index, scene] of scenes.entries()) {
                scene.classList.toggle('is-current', index === activeIndex);
                scene.setAttribute('aria-hidden', String(index !== activeIndex));
            }
        }
    }

    function requestUpdate() {
        if (allowImmersion.matches && !nextFrame) {
            nextFrame = requestAnimationFrame(updateStory);
        }
    }

    function measurePin() {
        if (allowImmersion.matches) {
            story.style.setProperty('--pin-height', `${pin.offsetHeight}px`);
            requestUpdate();
        }
    }

    function syncLayout() {
        if (allowImmersion.matches) {
            stage.append(...scenes);
            pin.hidden = false;
            story.classList.add('is-immersive');
            measurePin();
        } else {
            cancelAnimationFrame(nextFrame);
            nextFrame = 0;
            pin.hidden = true;
            story.classList.remove('is-immersive');
            currentIndex = -1;

            for (const [index, scene] of scenes.entries()) {
                scene.removeAttribute('aria-hidden');
                steps[index].append(scene);
            }
        }
    }

    new ResizeObserver(measurePin).observe(pin);
    allowImmersion.addEventListener('change', syncLayout);
    window.addEventListener('scroll', requestUpdate, { passive: true });
    window.addEventListener('resize', measurePin);
    window.addEventListener('pageshow', requestUpdate);
    syncLayout();
}

const contact = document.querySelector('[data-contact-form]');

if (contact) {
    const purpose = contact.querySelector('[data-contact-purpose]');

    function syncContactFields() {
        const trial = purpose.value === 'trial';

        for (const field of contact.querySelectorAll('[data-trial-field], [data-trial-help]')) {
            field.hidden = !trial;
        }
        for (const field of contact.querySelectorAll('[data-trial-required]')) {
            field.required = trial;
            field.disabled = !trial && Boolean(field.closest('[data-trial-field]'));
        }
        contact.querySelector('[data-contact-message]').required = !trial;
        const submit = contact.querySelector('[data-contact-submit]');
        submit.disabled = false;
        submit.textContent = trial ? submit.dataset.trialLabel : submit.dataset.contactLabel;
    }

    purpose.addEventListener('change', syncContactFields);
    window.addEventListener('pageshow', syncContactFields);
    contact.addEventListener('submit', () => {
        const submit = contact.querySelector('[data-contact-submit]');
        submit.disabled = true;
        submit.textContent = submit.dataset.sendingLabel;
    });
    for (const link of document.querySelectorAll('[data-contact-link]')) {
        link.addEventListener('click', event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }
            event.preventDefault();
            purpose.value = link.dataset.contactLink;
            syncContactFields();
            window.location.hash = 'contatti';
            purpose.focus({ preventScroll: true });
        });
    }

    syncContactFields();
    contact.querySelector('[data-contact-feedback]')?.focus();
}
