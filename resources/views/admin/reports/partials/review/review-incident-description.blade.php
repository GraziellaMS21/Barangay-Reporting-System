@php
    $assignmentEvidence = $assignmentEvidence ?? false;
    $evidenceAnswers = $assignmentEvidence ? [] : $answers;
    $evidenceQuestions = $assignmentEvidence ? [] : $questionSchema;
@endphp

        {{-- Original Resident Description --}}
        <div>
          <div class="flex items-center justify-between gap-2 mb-1.5">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Original description</span>
            @if(! $assignmentEvidence && $voiceAudio && $voiceAudio->ai_description && trim($voiceAudio->ai_description) !== trim($residentDescription))
              <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200 px-2 py-0.5 text-[10px] font-bold">
                <i class="fa-solid fa-user-pen" aria-hidden="true"></i> Edited by resident
              </span>
            @endif
          </div>
          <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
            <p id="dossier-orig-desc" class="{{ $assignmentEvidence ? 'whitespace-pre-wrap break-words' : 'rw-clamp' }} text-xs sm:text-sm text-slate-800 leading-relaxed m-0">{{ $report->description }}</p>
            @unless($assignmentEvidence)
            <button type="button" id="dossier-desc-toggle" class="hidden mt-1.5 text-xs font-bold text-blue-600 hover:underline">View more</button>
            @endunless
          </div>

          @if($report->people_at_risk || $report->is_ongoing || $report->is_recurring || count($evidenceAnswers) > 0)
            <div class="flex flex-wrap gap-1.5 mt-2.5">
              @if($report->people_at_risk)
                <span class="inline-flex items-center gap-1 rounded-lg bg-rose-50 text-rose-800 border border-rose-200 px-2 py-1 text-[11px] font-semibold">
                  <i class="fa-solid fa-person-circle-exclamation" aria-hidden="true"></i> Someone in danger
                </span>
              @endif
              @if($report->is_ongoing)
                <span class="inline-flex items-center gap-1 rounded-lg bg-blue-50 text-blue-800 border border-blue-200 px-2 py-1 text-[11px] font-semibold">
                  <i class="fa-solid fa-clock" aria-hidden="true"></i> Happening now
                </span>
              @endif
              @if($report->is_recurring)
                <span class="inline-flex items-center gap-1 rounded-lg bg-blue-50 text-blue-800 border border-blue-200 px-2 py-1 text-[11px] font-semibold">
                  <i class="fa-solid fa-repeat" aria-hidden="true"></i> Recurring
                </span>
              @endif
              @foreach($evidenceQuestions as $question)
                @php
                  $questionKey = $question['key'] ?? null;
                  $answerExists = $questionKey !== null && array_key_exists($questionKey, $evidenceAnswers) && $evidenceAnswers[$questionKey] !== null && $evidenceAnswers[$questionKey] !== '';
                  $answerValue = $answerExists ? $evidenceAnswers[$questionKey] : null;
                  $answerLabel = is_array($answerValue)
                      ? implode(', ', array_filter($answerValue, fn ($value) => $value !== null && $value !== ''))
                      : (in_array((string) $answerValue, ['0', '1'], true)
                          ? ((string) $answerValue === '1' ? 'Yes' : 'No')
                          : $answerValue);
                @endphp
                @if($answerExists)
                  <span class="inline-flex items-center rounded-lg bg-blue-50 text-blue-800 border border-blue-200 px-2 py-1 text-[11px] font-semibold">
                    {{ $question['label'] ?? $questionKey }}: {{ $answerLabel }}
                  </span>
                @endif
              @endforeach
              @foreach($evidenceAnswers as $answerKey => $answerValue)
                @php
                  $hasQuestionLabel = collect($evidenceQuestions)->contains(fn ($q) => ($q['key'] ?? null) === $answerKey);
                  $fallbackAnswerExists = ! $hasQuestionLabel && $answerValue !== null && $answerValue !== '';
                  $fallbackAnswerLabel = is_array($answerValue)
                      ? implode(', ', array_filter($answerValue, fn ($value) => $value !== null && $value !== ''))
                      : (in_array((string) $answerValue, ['0', '1'], true)
                          ? ((string) $answerValue === '1' ? 'Yes' : 'No')
                          : $answerValue);
                @endphp
                @if($fallbackAnswerExists)
                  <span class="inline-flex items-center rounded-lg bg-blue-50 text-blue-800 border border-blue-200 px-2 py-1 text-[11px] font-semibold">
                    {{ str($answerKey)->replace('_', ' ')->title() }}: {{ $fallbackAnswerLabel }}
                  </span>
                @endif
              @endforeach
            </div>
          @endif
        </div>

