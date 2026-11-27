(function () {
    let tooltipId = 0;
    const popoversByWrap = new WeakMap();
    const wrapsByPopover = new WeakMap();

    function positionMatchPopover(wrap) {
        const trigger = wrap.querySelector('.match-factor-trigger');
        let popover = popoversByWrap.get(wrap);
        if (!popover) {
            popover = wrap.querySelector('.match-factor-popover');
            if (popover) {
                popoversByWrap.set(wrap, popover);
                wrapsByPopover.set(popover, wrap);
            }
        }
        if (!trigger || !popover) return;

        if (popover.parentElement !== document.body) {
            document.body.appendChild(popover);
        }
        popover.style.display = 'block';

        const triggerRect = trigger.getBoundingClientRect();
        const popoverRect = popover.getBoundingClientRect();
        const viewportPadding = 20;
        const gap = 8;
        let left = triggerRect.left + (triggerRect.width / 2) - (popoverRect.width / 2);
        let top = triggerRect.bottom + gap;

        left = Math.max(viewportPadding, Math.min(left, window.innerWidth - popoverRect.width - viewportPadding));

        if (top + popoverRect.height > window.innerHeight - viewportPadding) {
            const aboveTop = triggerRect.top - popoverRect.height - gap;
            top = aboveTop >= viewportPadding ? aboveTop : viewportPadding;
        }

        popover.style.left = `${Math.round(left)}px`;
        popover.style.top = `${Math.round(top)}px`;
    }

    function hideMatchPopover(wrap) {
        const popover = popoversByWrap.get(wrap);
        if (!popover) return;
        popover.style.display = 'none';
        wrap.appendChild(popover);
    }

    function getPopoverWrap(target) {
        const popover = target.closest('.match-factor-popover');
        if (popover) return wrapsByPopover.get(popover) || null;
        return target.closest('.match-factor-wrap');
    }

    function isInsideMatchTooltip(wrap, target) {
        const popover = popoversByWrap.get(wrap);
        return Boolean(target && (wrap.contains(target) || (popover && popover.contains(target))));
    }

    document.addEventListener('pointerover', (event) => {
        const wrap = getPopoverWrap(event.target);
        if (wrap) positionMatchPopover(wrap);
    });

    document.addEventListener('pointerout', (event) => {
        const wrap = getPopoverWrap(event.target);
        if (!wrap || isInsideMatchTooltip(wrap, event.relatedTarget)) return;
        if (!wrap.querySelector('.match-factor-trigger').matches(':focus')) hideMatchPopover(wrap);
    });

    document.addEventListener('focusin', (event) => {
        const trigger = event.target.closest('.match-factor-trigger');
        if (trigger) positionMatchPopover(trigger.closest('.match-factor-wrap'));
    });

    document.addEventListener('focusout', (event) => {
        const trigger = event.target.closest('.match-factor-trigger');
        if (!trigger) return;
        const wrap = trigger.closest('.match-factor-wrap');
        window.setTimeout(() => {
            if (!trigger.matches(':focus')) hideMatchPopover(wrap);
        }, 0);
    });

    function repositionVisiblePopovers() {
        document.querySelectorAll('.match-factor-wrap:hover .match-factor-trigger, .match-factor-trigger:focus')
            .forEach((trigger) => positionMatchPopover(trigger.closest('.match-factor-wrap')));
    }

    window.addEventListener('resize', repositionVisiblePopovers);
    window.addEventListener('scroll', repositionVisiblePopovers, true);

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        })[character]);
    }

    window.renderMatchFactorTooltip = function (score, factors, semanticAvailable = false) {
        const currentId = `match-factors-${++tooltipId}`;
        const scoreValue = Math.max(0, Math.min(100, Math.round(Number(score) || 0)));
        const rows = Array.isArray(factors) ? factors : [];
        const factorMarkup = rows.length
            ? rows.map((factor) => {
                const status = ['matched', 'partial', 'not_matched', 'not_specified', 'warning'].includes(factor.status)
                    ? factor.status
                    : 'not_specified';
                const statusLabels = {
                    matched: 'Matched',
                    partial: 'Partial',
                    not_matched: 'Not matched',
                    not_specified: 'Not provided',
                    warning: 'Warning',
                };
                return `<li class="match-factor-row match-factor-${status}">
                    <span class="match-factor-status">${statusLabels[status]} · ${Math.round(Number(factor.score) || 0)}%</span>
                    <span><strong>${escapeHtml(factor.label)} (${Number(factor.weight || 0).toFixed(1)}% weight)</strong><span class="match-factor-detail">${escapeHtml(factor.detail)} · contributes ${Number(factor.contribution || 0).toFixed(1)} points</span></span>
                </li>`;
            }).join('')
            : '<li class="match-factor-empty">No profile comparison details are available.</li>';
        const semanticUsed = rows.some((factor) => factor.semantic_used);
        const methodNote = semanticUsed
            ? 'AI identified semantic equivalents; the final score is rule-based.'
            : (semanticAvailable === 'preview'
                ? 'This live estimate uses text and rule-based comparisons; background matching may include semantic AI assistance. The final score remains rule-based.'
                : (semanticAvailable
                    ? 'AI found no additional semantic equivalents; exact matches determined the item comparisons.'
                    : 'AI is temporarily offline or processing; smart learned synonyms were applied, and matches are queued to re-evaluate with AI once available.'));

        return `<span class="match-factor-wrap">
            <span class="match-factor-trigger ${scoreValue >= 70 ? 'score-high' : (scoreValue >= 40 ? 'score-medium' : 'score-low')}" tabindex="0" aria-describedby="${currentId}" aria-label="${scoreValue}% match. Hover or focus to see profile comparisons.">
                ${scoreValue}% Match <span class="match-factor-info" aria-hidden="true">ⓘ</span>
            </span>
            <span id="${currentId}" class="match-factor-popover" role="tooltip">
                <strong class="match-factor-heading">Profile compared with listing</strong>
                <span class="match-factor-score">Overall match score: ${scoreValue}%</span>
                <ul>${factorMarkup}</ul>
                <span class="match-factor-note">The score is the equal-weight average of all profile factors above. A factor with no provider requirement is considered matched at 100%. ${methodNote} Review the listing and full profile before making a decision.</span>
            </span>
        </span>`;
    };
})();
