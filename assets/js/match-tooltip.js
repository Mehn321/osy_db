(function () {
    let tooltipId = 0;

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
                const status = ['matched', 'partial', 'not_matched', 'not_specified'].includes(factor.status)
                    ? factor.status
                    : 'not_specified';
                const statusLabels = {
                    matched: 'Matched',
                    partial: 'Partial',
                    not_matched: 'Not matched',
                    not_specified: 'Not provided',
                };
                return `<li class="match-factor-row match-factor-${status}">
                    <span class="match-factor-status">${statusLabels[status]} · ${Math.round(Number(factor.score) || 0)}%</span>
                    <span><strong>${escapeHtml(factor.label)} (${Number(factor.weight || 0).toFixed(1)}% weight)</strong><span class="match-factor-detail">${escapeHtml(factor.detail)} · contributes ${Number(factor.contribution || 0).toFixed(1)} points</span></span>
                </li>`;
            }).join('')
            : '<li class="match-factor-empty">No profile comparison details are available.</li>';
        const semanticUsed = rows.some((factor) => factor.semantic_used);

        return `<span class="match-factor-wrap">
            <span class="match-factor-trigger ${scoreValue >= 70 ? 'score-high' : (scoreValue >= 40 ? 'score-medium' : 'score-low')}" tabindex="0" aria-describedby="${currentId}" aria-label="${scoreValue}% match. Hover or focus to see profile comparisons.">
                ${scoreValue}% Match <span class="match-factor-info" aria-hidden="true">ⓘ</span>
            </span>
            <span id="${currentId}" class="match-factor-popover" role="tooltip">
                <strong class="match-factor-heading">Profile compared with listing</strong>
                <span class="match-factor-score">Overall match score: ${scoreValue}%</span>
                <ul>${factorMarkup}</ul>
                <span class="match-factor-note">The score is the equal-weight average of all profile factors above. A factor with no provider requirement is considered matched at 100%. ${semanticUsed ? 'AI identified semantic equivalents; the final score is rule-based.' : (semanticAvailable ? 'AI found no additional semantic equivalents; exact matches determined the item comparisons.' : 'Semantic matching was unavailable; exact text matching determined the item comparisons.')} Review the listing and full profile before making a decision.</span>
            </span>
        </span>`;
    };
})();
