<script>
(() => {
  const form = document.getElementById('complaintFieldsForm');
  const bar = form?.querySelector('[data-complaint-analysis]');
  if (!bar || bar.dataset.initialized) return;
  bar.dataset.initialized = 'true';

  @include('components.review.apply-ai-value')

  const rows = [...form.querySelectorAll('[data-review-row]')];
  const narrative = form.elements.what_happened;
  const actions = form.elements.ai_actions;
  const analyze = bar.querySelector('[data-complaint-analyze]');
  const acceptAll = bar.querySelector('[data-accept-all]');
  const stateBadge = bar.querySelector('[data-ai-state-badge]');
  const message = bar.querySelector('[data-ai-state-message]');
  const confidence = bar.querySelector('[data-ai-confidence]');
  const count = bar.querySelector('[data-reviewed-count]');
  const minimum = Number(bar.dataset.minimumLength);
  const labels = { idle: 'Not started', analyzing: 'Analyzing', ready: 'AI ready', failed: 'AI failed' };
  const choices = {
    original: ['Resident', 'review-badge-gray'],
    ai_suggestion: ['Accepted', 'review-badge-green'],
    edited: ['Edited', 'review-badge-amber'],
  };
  let state = {{ Illuminate\Support\Js::from($aiReview) }};
  let events = [];
  try {
    const input = JSON.parse(actions?.value || '[]');
    if (Array.isArray(input)) events = input;
  } catch {}
  let basis = bar.dataset.analysisBasis.trim();
  let applying = false;
  let appliedNarrative = null;
  let pending = false;
  const saved = {{ Illuminate\Support\Js::from($intake->ai_review_decisions ?? []) }};
  const decisions = new Map();

  for (const row of rows) {
    const field = row.dataset.field;
    const decision = saved[field];
    if (decision && state.result_id && decision.result_id === state.result_id) decisions.set(field, decision.source);
  }
  for (const event of events) {
    const original = event.action === 'use_original';
    if (!original && event.result_id !== state.result_id) continue;
    for (const row of rows) {
      const field = row.dataset.field;
      if (!Object.hasOwn(event.after ?? {}, field)) continue;
      const value = row.querySelector('[data-final-control]').value;
      decisions.set(field, value !== event.after[field] ? 'edited' : (original ? 'original' : 'ai_suggestion'));
      if (field === 'what_happened' && value === event.after[field]) appliedNarrative = value.trim();
    }
  }

  const staleResult = () => state.status === 'ready' && (state.stale ||
    (narrative.value.trim() !== basis && narrative.value.trim() !== appliedNarrative));

  function render() {
    const stale = staleResult();
    const ready = state.status === 'ready' && !stale;
    const busy = pending || state.status === 'analyzing';
    const fields = Object.keys(state.suggestions);
    const insufficient = narrative.value.trim().length < minimum;

    stateBadge.textContent = busy ? labels.analyzing : stale ? 'AI suggestions outdated' : labels[state.status];
    stateBadge.className = 'review-badge ' + (busy ? 'review-badge-gray' :
      ready ? 'review-badge-blue' : state.status === 'failed' || stale ? 'review-badge-amber' : 'review-badge-gray');
    bar.querySelector('[data-ai-spinner]').hidden = !busy;
    confidence.hidden = busy || state.status !== 'ready' || state.confidence === null;
    confidence.textContent = state.confidence === null ? '' : 'Confidence ' + Math.round(state.confidence * 100) + '%';
    count.textContent = fields.filter(field => decisions.has(field)).length + ' of ' + fields.length + ' reviewed';

    if (busy) {
      message.textContent = 'Analysis is running. You can keep editing.';
    } else if (analyze && insufficient) {
      message.textContent = 'Add at least ' + minimum + ' characters of incident details before analyzing.';
    } else if (stale) {
      message.textContent = 'The current narrative differs from the one analyzed. Re-analyze for current suggestions.';
    } else if (state.status === 'failed') {
      message.textContent = state.message || 'AI suggestions are unavailable. You can continue manually.';
    } else {
      message.textContent = ready ? (fields.length ? 'Review the suggestions below and save your final particulars when ready.' :
        'No supported details were found. You can continue reviewing manually.') : '';
    }

    if (analyze) {
      analyze.hidden = ready || busy;
      analyze.disabled = insufficient || busy;
      analyze.querySelector('[data-complaint-analyze-label]').textContent = stale ? 'Re-analyze' : state.status === 'failed' ? 'Retry' : 'Analyze with AI';
    }
    if (acceptAll) {
      const remaining = rows.some(row => state.suggestions[row.dataset.field] && !decisions.has(row.dataset.field));
      acceptAll.hidden = !ready || busy || fields.length === 0;
      acceptAll.disabled = !remaining || busy;
    }
    for (const row of rows) {
      const field = row.dataset.field;
      const suggestion = state.suggestions[field];
      row.querySelector('[data-ai-comparison]').hidden = !suggestion;
      row.querySelector('[data-ai-value-display]').textContent = suggestion ?? '';
      for (const button of row.querySelectorAll('[data-use-ai], [data-accept-row]')) {
        button.hidden = !ready || !suggestion;
        button.disabled = busy;
      }
      const badge = row.querySelector('[data-final-state]');
      const choice = choices[decisions.get(field)];
      badge.hidden = !suggestion || !choice;
      if (choice) {
        badge.textContent = choice[0];
        badge.className = 'review-badge ' + choice[1];
      }
    }
  }

  function apply(action, selectedRows) {
    const event = { action, result_id: state.result_id, before: {}, after: {} };
    applying = true;
    for (const row of selectedRows) {
      const field = row.dataset.field;
      const control = row.querySelector('[data-final-control]');
      const original = action === 'use_original';
      event.before[field] = control.value;
      applyReviewValue(control, original ? row.dataset.residentValue : state.suggestions[field], original ? 'input' : 'change');
      event.after[field] = control.value;
      decisions.set(field, original ? 'original' : 'ai_suggestion');
      if (field === 'what_happened') appliedNarrative = control.value.trim();
    }
    applying = false;
    if (selectedRows.length) {
      events.push(event);
      actions.value = JSON.stringify(events);
    }
    render();
  }

  for (const row of rows) {
    row.querySelector('[data-final-control]').addEventListener('input', () => {
      if (applying) return;
      decisions.set(row.dataset.field, 'edited');
      render();
    });
    row.querySelector('[data-use-original]')?.addEventListener('click', () => apply('use_original', [row]));
    row.querySelector('[data-use-ai]')?.addEventListener('click', () => apply('use_ai', [row]));
    row.querySelector('[data-accept-row]')?.addEventListener('click', () => apply('accept_ai', [row]));
  }
  acceptAll?.addEventListener('click', () => {
    apply('accept_all', rows.filter(row => state.suggestions[row.dataset.field] && !decisions.has(row.dataset.field)));
  });

  const failed = text => ({ status: 'failed', stale: false, confidence: null, suggestions: {}, result_id: null, message: text });
  async function poll() {
    if (!bar.isConnected || state.status !== 'analyzing') return;
    try {
      const response = await fetch(bar.dataset.statusUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
      if (!response.ok) throw new Error();
      const result = await response.json();
      if (state.result_id !== result.result_id) decisions.clear();
      state = result;
      basis = bar.dataset.analysisBasis.trim();
      appliedNarrative = null;
    } catch {
      state = failed('The analysis status could not be loaded. You can retry or continue manually.');
    }
    render();
    if (state.status === 'analyzing') setTimeout(poll, 1500);
  }

  analyze?.addEventListener('click', async () => {
    const draft = narrative.value.trim();
    const url = state.status === 'failed' ? bar.dataset.retryUrl : bar.dataset.analyzeUrl;
    pending = true;
    render();
    try {
      const response = await fetch(url, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': form.elements._token.value,
        },
        body: JSON.stringify({ narrative: draft }),
      });
      if (!response.ok) throw new Error();
      const result = await response.json();
      if (state.result_id !== result.result_id) decisions.clear();
      state = result;
      basis = draft;
      appliedNarrative = null;
    } catch {
      state = failed('AI analysis could not be completed. You can retry or continue manually.');
    } finally {
      pending = false;
      render();
      if (state.status === 'analyzing') setTimeout(poll, 1500);
    }
  });

  render();
  if (state.status === 'analyzing') setTimeout(poll, 1500);
})();
</script>
