@props([
    'targetInput' => 'description',
    'origin' => 'resident',
    'maxSeconds' => (int) config('voice.max_seconds', 120),
    'analyzeUrl' => null,
    'consentCheckboxId' => null,
])

@php
    $demoSampleEnabled = (bool) config('voice.demo_sample_enabled', false) || app()->environment('local', 'testing');
    $recorderId = 'voice_rec_' . \Illuminate\Support\Str::random(8);
@endphp

<div id="{{ $recorderId }}" class="voice-recorder-wrapper" style="margin-bottom:1rem;"
     data-target-input="{{ $targetInput }}"
     data-origin="{{ $origin }}"
     data-transcribe-url="{{ route('reports.voice.transcribe') }}"
     data-analyze-url="{{ $analyzeUrl }}"
     data-consent-checkbox-id="{{ $consentCheckboxId }}"
     data-csrf="{{ csrf_token() }}"
     data-max-seconds="{{ $maxSeconds }}">

  {{-- Hidden input for form submission --}}
  <input type="hidden" name="audio_token" id="{{ $recorderId }}_token" value="">
  <input type="hidden" name="voice_consent_at" id="{{ $recorderId }}_consent_at" value="">

  @if($origin === 'resident')
    {{-- Call-inspired Automated Voice Session UI for Residents --}}
    <div class="voice-session-card" style="background:#0b1f4b;color:#ffffff;border-radius:16px;padding:1.25rem;box-shadow:0 10px 25px -5px rgba(11,31,75,0.3);position:relative;overflow:hidden;">
      {{-- Ambient header inside session --}}
      <div style="display:flex;align-items:center;justify-content:space-between;gap:0.75rem;border-bottom:1px solid rgba(255,255,255,0.12);padding-bottom:0.75rem;margin-bottom:1rem;">
        <div style="display:flex;align-items:center;gap:0.6rem;">
          <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#10b981;box-shadow:0 0 8px #10b981;"></span>
          <span style="font-size:0.75rem;letter-spacing:0.06em;text-transform:uppercase;color:#cbd5e1;font-weight:700;">Barangay Calarian · Automated Voice Session</span>
        </div>
        <button type="button" class="voice-tts-toggle" title="Toggle voice instructions audio"
                style="background:rgba(255,255,255,0.12);border:none;border-radius:8px;padding:0.25rem 0.55rem;color:#e2e8f0;font-size:0.75rem;cursor:pointer;display:inline-flex;align-items:center;gap:0.35rem;">
          <i class="fa-solid fa-volume-high voice-tts-icon"></i>
          <span class="voice-tts-label">Voice guide: ON</span>
        </button>
      </div>

      {{-- Center Interactive Waveform / Session Stage Display --}}
      <div class="voice-session-stage-display" style="text-align:center;padding:0.5rem 0.25rem 1rem;">
        {{-- Pulsing Assistant Icon --}}
        <div class="voice-avatar-orb" style="width:72px;height:72px;margin:0 auto 0.85rem;border-radius:50%;background:linear-gradient(135deg, #1d4ed8, #2563eb);display:grid;place-items:center;font-size:1.8rem;color:#ffffff;box-shadow:0 0 0 6px rgba(37,99,235,0.25);transition:all 0.3s ease;">
          <i class="fa-solid fa-microphone-lines voice-avatar-icon"></i>
        </div>

        {{-- Live Prompt / Spoken Instruction Box --}}
        <div class="voice-instruction-box" style="background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.15);border-radius:12px;padding:0.85rem 1rem;max-width:32rem;margin:0 auto;text-align:left;">
          <div class="voice-stage-headline" style="font-size:0.95rem;font-weight:700;color:#ffffff;display:flex;align-items:center;gap:0.45rem;">
            <i class="fa-solid fa-robot" style="color:#60a5fa;"></i>
            <span class="voice-headline-text">Welcome to the Voice Reporting Assistant</span>
          </div>
          <p class="voice-stage-message" style="margin:0.35rem 0 0;font-size:0.82rem;color:#cbd5e1;line-height:1.45;">
            This is an automated reporting service, not a live call with barangay personnel. With your permission, your concern will be recorded, transcribed by AI, and made available to authorized barangay personnel.
          </p>
          <div class="voice-speech-detect-pill" style="display:none;margin-top:0.55rem;font-size:0.75rem;color:#93c5fd;font-weight:600;display:flex;align-items:center;gap:0.4rem;">
            <i class="fa-solid fa-ear-listen fa-bounce"></i>
            <span class="voice-detect-text">Waiting for your Response (say "Yes" or "No")...</span>
          </div>

          {{-- Live Sound Wave / Audio Frequency Visualizer during listening/recording --}}
          <div class="voice-soundwave-container" style="display:none;margin-top:0.75rem;align-items:center;justify-content:center;gap:4px;height:28px;">
            <span class="vwave-bar" style="width:4px;height:6px;border-radius:2px;background:#60a5fa;transition:height 0.08s ease;"></span>
            <span class="vwave-bar" style="width:4px;height:12px;border-radius:2px;background:#3b82f6;transition:height 0.08s ease;"></span>
            <span class="vwave-bar" style="width:4px;height:20px;border-radius:2px;background:#2563eb;transition:height 0.08s ease;"></span>
            <span class="vwave-bar" style="width:4px;height:14px;border-radius:2px;background:#60a5fa;transition:height 0.08s ease;"></span>
            <span class="vwave-bar" style="width:4px;height:24px;border-radius:2px;background:#38bdf8;transition:height 0.08s ease;"></span>
            <span class="vwave-bar" style="width:4px;height:16px;border-radius:2px;background:#2563eb;transition:height 0.08s ease;"></span>
            <span class="vwave-bar" style="width:4px;height:8px;border-radius:2px;background:#60a5fa;transition:height 0.08s ease;"></span>
            <span class="vwave-bar" style="width:4px;height:22px;border-radius:2px;background:#38bdf8;transition:height 0.08s ease;"></span>
            <span class="vwave-bar" style="width:4px;height:14px;border-radius:2px;background:#3b82f6;transition:height 0.08s ease;"></span>
            <span class="vwave-bar" style="width:4px;height:6px;border-radius:2px;background:#60a5fa;transition:height 0.08s ease;"></span>
            <span style="font-size:0.72rem;color:#93c5fd;font-weight:600;margin-left:0.5rem;letter-spacing:0.02em;" class="voice-mic-active-hint">
              <i class="fa-solid fa-microphone-lines"></i> Microphone listening...
            </span>
          </div>
        </div>
      </div>

      {{-- Stage Controls Area --}}
      <div class="voice-stage-controls" style="margin-top:0.5rem;">
        {{-- 1. Consent State Buttons --}}
        <div class="voice-consent-actions" style="display:flex;align-items:center;justify-content:center;gap:0.75rem;flex-wrap:wrap;">
          <button type="button" class="voice-btn-record voice-btn-agree"
                  style="min-height:44px;display:inline-flex;align-items:center;gap:0.5rem;padding:0.6rem 1.25rem;border-radius:0.5rem;font-size:0.88rem;font-weight:700;background:#2563eb;color:#ffffff;border:none;cursor:pointer;box-shadow:0 4px 12px rgba(37,99,235,0.4);transition:all 0.15s ease;">
            <i class="fa-solid fa-circle-check"></i>
            <span>I agree, start recording</span>
            <span style="font-size:0.75rem;opacity:0.85;font-weight:400;">(max {{ $maxSeconds }}s)</span>
          </button>

          <button type="button" class="voice-btn-decline"
                  style="min-height:44px;display:inline-flex;align-items:center;gap:0.45rem;padding:0.6rem 1rem;border-radius:0.5rem;font-size:0.85rem;font-weight:600;background:rgba(255,255,255,0.1);color:#cbd5e1;border:1px solid rgba(255,255,255,0.2);cursor:pointer;">
            <i class="fa-solid fa-circle-xmark"></i>
            <span>I decline</span>
          </button>
        </div>

        {{-- 2. Declined State Notice --}}
        <div class="voice-declined-state" style="display:none;text-align:center;padding:0.75rem;background:rgba(239,68,68,0.15);border:1px solid rgba(239,68,68,0.3);border-radius:10px;">
          <p style="margin:0 0 0.5rem;font-size:0.85rem;color:#fca5a5;font-weight:600;">
            Your concern will not be recorded. You may continue using the manual reporting form.
          </p>
          <button type="button" class="voice-btn-return" onclick="closeVoiceModal()"
                  style="padding:0.45rem 1rem;border-radius:8px;background:#ffffff;color:#0b1f4b;border:none;font-weight:700;font-size:0.82rem;cursor:pointer;">
            Return to Manual Form
          </button>
        </div>

        {{-- 3. Ready to Record State --}}
        <div class="voice-ready-record-state" style="display:none;text-align:center;padding:1.25rem 1rem;background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.15);border-radius:14px;">
          <p style="margin:0 0 1rem;font-size:0.95rem;color:#f1f5f9;font-weight:600;">
            <i class="fa-solid fa-microphone mr-1" style="color:#60a5fa;"></i> Please press the button to start recording your concern.
          </p>
          <div style="display:flex;align-items:center;justify-content:center;gap:0.75rem;flex-wrap:wrap;">
            <button type="button" class="voice-btn-start-record"
                    style="min-height:48px;display:inline-flex;align-items:center;gap:0.6rem;padding:0.65rem 1.6rem;border-radius:0.6rem;font-size:0.95rem;font-weight:700;background:#2563eb;color:#ffffff;border:none;cursor:pointer;box-shadow:0 4px 15px rgba(37,99,235,0.45);transition:all 0.15s ease;">
              <i class="fa-solid fa-circle-dot" style="color:#f87171;"></i>
              <span>Start Recording</span>
            </button>
            <button type="button" class="voice-btn-cancel-ready"
                    style="min-height:48px;display:inline-flex;align-items:center;gap:0.4rem;padding:0.65rem 1.1rem;border-radius:0.6rem;font-size:0.88rem;font-weight:600;background:rgba(255,255,255,0.1);color:#cbd5e1;border:1px solid rgba(255,255,255,0.2);cursor:pointer;">
              Cancel
            </button>
          </div>
        </div>

        {{-- 4. Recording Active State --}}
        <div class="voice-recording-state" style="display:none;padding:0.85rem 1rem;border-radius:10px;background:rgba(225,29,72,0.15);border:1px solid rgba(225,29,72,0.35);align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.75rem;">
          <div style="display:flex;align-items:center;gap:0.65rem;">
            <span class="voice-pulse-dot" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:#f43f5e;animation:pulse 1s infinite;box-shadow:0 0 8px #f43f5e;"></span>
            <span style="font-weight:700;color:#fecdd3;font-size:0.9rem;">Recording concern...</span>
            <span class="voice-timer" style="font-family:monospace;font-size:0.92rem;font-weight:700;color:#ffffff;background:rgba(0,0,0,0.3);padding:0.15rem 0.45rem;border-radius:6px;">00:00 / 02:00</span>
          </div>

          {{-- Live visual volume level meter --}}
          <div style="flex:1;max-width:180px;height:10px;background:rgba(255,255,255,0.2);border-radius:5px;overflow:hidden;display:flex;align-items:center;">
            <div class="voice-level-bar" style="width:0%;height:100%;background:#f43f5e;transition:width 0.1s ease;"></div>
          </div>

          <div style="display:flex;align-items:center;gap:0.5rem;">
            <button type="button" class="voice-btn-stop" style="display:inline-flex;align-items:center;gap:0.4rem;padding:0.45rem 0.9rem;border-radius:0.4rem;background:#e11d48;color:#fff;border:none;font-size:0.85rem;font-weight:700;cursor:pointer;box-shadow:0 3px 8px rgba(225,29,72,0.4);">
              <i class="fa-solid fa-stop"></i> Stop &amp; Transcribe
            </button>
            <button type="button" class="voice-btn-cancel" style="padding:0.45rem 0.75rem;border-radius:0.4rem;background:transparent;color:#fecdd3;border:1px solid rgba(255,255,255,0.25);font-size:0.82rem;cursor:pointer;">
              Cancel
            </button>
          </div>
        </div>

        {{-- 5. Processing / Transcribing State --}}
        <div class="voice-processing-state" style="display:none;padding:1.5rem 1rem;border-radius:12px;background:rgba(37,99,235,0.18);border:1px solid rgba(37,99,235,0.3);text-align:center;">
          <i class="fa-solid fa-spinner fa-spin" style="color:#60a5fa;font-size:1.8rem;margin-bottom:0.6rem;"></i>
          <div style="font-size:1rem;color:#ffffff;font-weight:700;">Transcribing your voice note with AI...</div>
          <p style="margin:0.35rem 0 0;font-size:0.82rem;color:#cbd5e1;">Extracting description, category, and relevant information for review.</p>
        </div>

        {{-- 6. Transcribed Review State (FC1 Review Screen) --}}
        <div class="voice-review-state" style="display:none;padding:1.25rem 1.4rem;border-radius:14px;background:#ffffff;color:#0b1f4b;border:1px solid #e2e8f0;box-shadow:0 10px 25px -5px rgba(0,0,0,0.1);">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.75rem;border-bottom:1px solid #f1f5f9;padding-bottom:0.5rem;">
            <div style="display:flex;align-items:center;gap:0.5rem;">
              <span style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:50%;background:#dbeafe;color:#1e40af;font-size:0.85rem;">
                <i class="fa-solid fa-file-lines"></i>
              </span>
              <strong style="font-size:0.95rem;color:#0f172a;">Review Transcribed Concern</strong>
            </div>
            <span style="font-size:0.75rem;color:#64748b;font-weight:600;">You can edit before accepting</span>
          </div>

          <p style="margin:0 0 0.6rem;font-size:0.82rem;color:#475569;line-height:1.4;">
            Here is the transcription of your concern. Please review it carefully. You can accept it to fill into the form, retry recording, or cancel without changing the form.
          </p>

          {{-- Editable Transcription Preview Box --}}
          <div style="margin-bottom:0.85rem;">
            <label for="voice-transcription-preview-{{ $recorderId }}" style="display:block;font-size:0.78rem;font-weight:700;color:#334155;margin-bottom:0.35rem;text-transform:uppercase;letter-spacing:0.04em;">
              Transcribed Concern / Description
            </label>
            <textarea id="voice-transcription-preview-{{ $recorderId }}" class="voice-transcription-preview" rows="4"
                      style="width:100%;box-sizing:border-box;padding:0.75rem 0.85rem;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.92rem;color:#0f172a;line-height:1.5;resize:vertical;font-family:inherit;background:#f8fafc;"
                      placeholder="Transcribed concern will appear here..."></textarea>
          </div>

          {{-- Detected Metadata Badges --}}
          <div class="voice-review-meta" style="display:flex;align-items:center;flex-wrap:wrap;gap:0.5rem;margin-bottom:0.85rem;">
            <span class="voice-meta-cat-badge" style="display:none;align-items:center;gap:0.35rem;padding:0.25rem 0.65rem;border-radius:999px;background:#eff6ff;color:#1e40af;font-size:0.78rem;font-weight:700;border:1px solid #bfdbfe;">
              <i class="fa-solid fa-tag"></i> <span class="voice-meta-cat-text"></span>
            </span>
            <span class="voice-meta-purok-badge" style="display:none;align-items:center;gap:0.35rem;padding:0.25rem 0.65rem;border-radius:999px;background:#f0fdf4;color:#166534;font-size:0.78rem;font-weight:700;border:1px solid #bbf7d0;">
              <i class="fa-solid fa-map-pin"></i> <span class="voice-meta-purok-text"></span>
            </span>
            <span class="voice-meta-emg-badge" style="display:none;align-items:center;gap:0.35rem;padding:0.25rem 0.65rem;border-radius:999px;background:#fef2f2;color:#991b1b;font-size:0.78rem;font-weight:700;border:1px solid #fecaca;">
              <i class="fa-solid fa-triangle-exclamation"></i> Emergency Detected
            </span>
          </div>

          {{-- Audio preview player --}}
          <div style="margin-bottom:1rem;background:#f1f5f9;border-radius:8px;padding:0.5rem 0.75rem;display:flex;align-items:center;gap:0.75rem;">
            <span style="font-size:0.78rem;font-weight:700;color:#475569;white-space:nowrap;">
              <i class="fa-solid fa-volume-high mr-1"></i> Audio:
            </span>
            <audio class="voice-audio-preview" controls style="width:100%;height:32px;outline:none;"></audio>
          </div>

          {{-- Notice Card for Uncertain / Failed Transcriptions --}}
          <div class="voice-notice-card" style="display:none;margin-bottom:1rem;padding:0.75rem;border-radius:8px;background:#fffbeb;border:1px solid #fef08a;color:#92400e;font-size:0.84rem;">
            <div style="display:flex;align-items:flex-start;gap:0.5rem;">
              <i class="fa-solid fa-triangle-exclamation" style="margin-top:0.15rem;color:#d97706;shrink:0;"></i>
              <span class="voice-notice-text">
                We couldn't clearly transcribe parts of your voice note. Barangay staff will listen and review it before processing.
              </span>
            </div>
          </div>

          {{-- Review Action Buttons (Accept, Retry, Not Accept) --}}
          <div style="display:flex;align-items:center;justify-content:flex-end;gap:0.75rem;flex-wrap:wrap;padding-top:0.75rem;border-top:1px solid #e2e8f0;">
            <button type="button" class="voice-btn-not-accept"
                    style="min-height:42px;display:inline-flex;align-items:center;gap:0.45rem;padding:0.5rem 1rem;border-radius:8px;font-size:0.86rem;font-weight:600;background:#f8fafc;color:#64748b;border:1.5px solid #cbd5e1;cursor:pointer;transition:all 0.15s ease;">
              <i class="fa-solid fa-xmark"></i>
              <span>Not Accept</span>
            </button>

            <button type="button" class="voice-btn-retry"
                    style="min-height:42px;display:inline-flex;align-items:center;gap:0.45rem;padding:0.5rem 1.15rem;border-radius:8px;font-size:0.86rem;font-weight:700;background:#eff6ff;color:#1d4ed8;border:1.5px solid #93c5fd;cursor:pointer;transition:all 0.15s ease;">
              <i class="fa-solid fa-rotate-left"></i>
              <span>Retry</span>
            </button>

            <button type="button" class="voice-btn-accept"
                    style="min-height:42px;display:inline-flex;align-items:center;gap:0.5rem;padding:0.55rem 1.4rem;border-radius:8px;font-size:0.9rem;font-weight:700;background:#16a34a;color:#ffffff;border:none;cursor:pointer;box-shadow:0 3px 10px rgba(22,163,74,0.3);transition:all 0.15s ease;">
              <i class="fa-solid fa-check"></i>
              <span>Accept &amp; Fill Form</span>
            </button>
          </div>
        </div>

        {{-- 7. Legacy Ready State for non-review modes / fallback --}}
        <div class="voice-ready-state" style="display:none;padding:0.95rem 1rem;border-radius:10px;background:rgba(16,185,129,0.15);border:1px solid rgba(16,185,129,0.35);">
          <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.5rem;">
            <div style="display:flex;align-items:center;gap:0.5rem;">
              <i class="fa-solid fa-circle-check" style="color:#34d399;font-size:1.15rem;"></i>
              <span style="font-weight:700;color:#ecfdf5;font-size:0.88rem;">Voice recording attached &amp; ready</span>
            </div>
            <button type="button" class="voice-btn-reset" style="padding:0.35rem 0.65rem;border-radius:0.375rem;background:rgba(255,255,255,0.15);border:1px solid rgba(255,255,255,0.25);font-size:0.76rem;color:#ffffff;cursor:pointer;">
              <i class="fa-solid fa-rotate-left"></i> Discard &amp; record again
            </button>
          </div>
        </div>
      </div>

      {{-- Secondary Options & Safeguards Strip --}}
      <div style="margin-top:1rem;padding-top:0.75rem;border-top:1px solid rgba(255,255,255,0.12);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.75rem;">
        <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
          <label class="voice-btn-upload" style="display:inline-flex;align-items:center;gap:0.4rem;padding:0.4rem 0.75rem;border-radius:0.4rem;font-size:0.8rem;font-weight:600;background:rgba(255,255,255,0.1);color:#e2e8f0;border:1px solid rgba(255,255,255,0.2);cursor:pointer;">
            <i class="fa-solid fa-upload"></i>
            <span>Upload audio file</span>
            <input type="file" accept="audio/*" class="voice-file-input" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0;">
          </label>

          @if($demoSampleEnabled)
            <button type="button" class="voice-btn-demo"
                    style="display:inline-flex;align-items:center;gap:0.35rem;padding:0.4rem 0.75rem;border-radius:0.4rem;font-size:0.8rem;background:rgba(255,255,255,0.06);color:#cbd5e1;border:1px dashed rgba(255,255,255,0.3);cursor:pointer;"
                    title="Simulated sample for test and demo evaluation">
              <i class="fa-solid fa-flask"></i> Load demo sample (simulated data)
            </button>
          @endif
        </div>

        <div class="voice-consent-line" style="display:flex;align-items:center;gap:0.4rem;font-size:0.76rem;color:#94a3b8;">
          <i class="fa-solid fa-shield-halved" style="color:#60a5fa;"></i>
          <span>My recording is processed by AI and seen by barangay staff only</span>
        </div>
      </div>

      <p class="voice-privacy-hint" style="margin:0.5rem 0 0;font-size:0.72rem;color:#94a3b8;line-height:1.35;">
        <i class="fa-solid fa-circle-info"></i> Speak naturally in English, Filipino, Bisaya, or Chavacano. Typing is recommended if you wish to remain strictly anonymous.
      </p>
    </div>
  @else
    {{-- Staff Phone Log Compact Recorder View --}}
    <div class="voice-idle-state" style="display:flex;align-items:center;flex-wrap:wrap;gap:0.75rem;">
      <button type="button" class="voice-btn-record"
              style="min-height:44px;display:inline-flex;align-items:center;gap:0.5rem;padding:0.55rem 1rem;border-radius:0.5rem;font-size:0.875rem;font-weight:600;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;cursor:pointer;transition:all 0.15s ease;">
        <i class="fa-solid fa-microphone" style="color:#2563eb;"></i>
        <span>Record voice note</span>
        <span style="font-size:0.75rem;opacity:0.8;font-weight:400;">(max {{ $maxSeconds }}s)</span>
      </button>

      <label class="voice-btn-upload" style="min-height:44px;display:inline-flex;align-items:center;gap:0.4rem;padding:0.55rem 0.85rem;border-radius:0.5rem;font-size:0.85rem;font-weight:500;background:#f8fafc;color:#475569;border:1px solid #cbd5e1;cursor:pointer;">
        <i class="fa-solid fa-upload"></i>
        <span>Upload audio file</span>
        <input type="file" accept="audio/*" class="voice-file-input" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0;">
      </label>

      @if($demoSampleEnabled)
        <button type="button" class="voice-btn-demo"
                style="min-height:44px;display:inline-flex;align-items:center;gap:0.35rem;padding:0.55rem 0.75rem;border-radius:0.5rem;font-size:0.8rem;background:#f1f5f9;color:#64748b;border:1px dashed #94a3b8;cursor:pointer;">
          <i class="fa-solid fa-flask"></i> Load demo sample
        </button>
      @endif
    </div>

    {{-- Staff Recording Active State --}}
    <div class="voice-recording-state" style="display:none;margin-top:0.75rem;padding:0.85rem 1rem;border-radius:0.5rem;background:#fff1f2;border:1px solid #fecdd3;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.75rem;">
      <div style="display:flex;align-items:center;gap:0.75rem;">
        <span class="voice-pulse-dot" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:#e11d48;animation:pulse 1s infinite;"></span>
        <span style="font-weight:700;color:#9f1239;font-size:0.9rem;">Recording...</span>
        <span class="voice-timer" style="font-family:monospace;font-size:0.9rem;font-weight:700;color:#881337;">00:00 / 02:00</span>
      </div>

      <div style="flex:1;max-width:180px;height:10px;background:#ffe4e6;border-radius:5px;overflow:hidden;display:flex;align-items:center;">
        <div class="voice-level-bar" style="width:0%;height:100%;background:#e11d48;transition:width 0.1s ease;"></div>
      </div>

      <div style="display:flex;align-items:center;gap:0.5rem;">
        <button type="button" class="voice-btn-stop" style="display:inline-flex;align-items:center;gap:0.4rem;padding:0.4rem 0.8rem;border-radius:0.375rem;background:#e11d48;color:#fff;border:none;font-size:0.85rem;font-weight:600;cursor:pointer;">
          <i class="fa-solid fa-stop"></i> Stop &amp; Transcribe
        </button>
        <button type="button" class="voice-btn-cancel" style="padding:0.4rem 0.6rem;border-radius:0.375rem;background:transparent;color:#9f1239;border:1px solid #fda4af;font-size:0.85rem;cursor:pointer;">
          Cancel
        </button>
      </div>
    </div>

    {{-- Staff Processing / Transcribing State --}}
    <div class="voice-processing-state" style="display:none;margin-top:0.75rem;padding:0.85rem 1rem;border-radius:0.5rem;background:#f8fafc;border:1px solid #e2e8f0;align-items:center;gap:0.75rem;">
      <i class="fa-solid fa-spinner fa-spin" style="color:#2563eb;font-size:1.1rem;"></i>
      <span style="font-size:0.875rem;color:#334155;font-weight:600;">Transcribing your voice note with AI...</span>
    </div>

    {{-- Staff Transcribed / Ready State --}}
    <div class="voice-ready-state" style="display:none;margin-top:0.75rem;padding:0.85rem 1rem;border-radius:0.5rem;background:#f0fdf4;border:1px solid #bbf7d0;">
      <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.5rem;">
        <div style="display:flex;align-items:center;gap:0.5rem;">
          <i class="fa-solid fa-circle-check" style="color:#16a34a;font-size:1.1rem;"></i>
          <span style="font-weight:700;color:#166534;font-size:0.875rem;">Voice recording attached</span>
        </div>
        <button type="button" class="voice-btn-reset" style="padding:0.3rem 0.6rem;border-radius:0.375rem;background:#fff;border:1px solid #cbd5e1;font-size:0.75rem;color:#475569;cursor:pointer;">
          <i class="fa-solid fa-rotate-left"></i> Discard &amp; record again
        </button>
      </div>

      <audio class="voice-audio-preview" controls style="width:100%;height:36px;margin-top:0.6rem;outline:none;"></audio>

      <div class="voice-notice-card" style="display:none;margin-top:0.6rem;padding:0.75rem;border-radius:0.375rem;background:#fffbeb;border:1px solid #fef08a;color:#92400e;font-size:0.85rem;">
        <div style="display:flex;align-items:flex-start;gap:0.5rem;">
          <i class="fa-solid fa-triangle-exclamation" style="margin-top:0.15rem;color:#d97706;shrink:0;"></i>
          <span class="voice-notice-text">
            We couldn't clearly transcribe parts of your voice note. Barangay staff will listen and review it before processing.
          </span>
        </div>
      </div>
    </div>
  @endif
</div>

<script>
(function() {
  const container = document.getElementById('{{ $recorderId }}');
  if (!container) return;

  const targetInputId = container.dataset.targetInput;
  const targetInput = document.getElementById(targetInputId);
  const origin = container.dataset.origin || 'resident';
  const transcribeUrl = container.dataset.transcribeUrl;
  const analyzeUrl = container.dataset.analyzeUrl;
  const endpointUrl = analyzeUrl || transcribeUrl;
  const consentCheckboxId = container.dataset.consentCheckboxId;
  const csrfToken = container.dataset.csrf;
  const maxSec = parseInt(container.dataset.maxSeconds, 10) || 120;

  const tokenInput = container.querySelector('#{{ $recorderId }}_token');
  const consentAtInput = container.querySelector('#{{ $recorderId }}_consent_at');
  const idleState = container.querySelector('.voice-idle-state');
  const recordingState = container.querySelector('.voice-recording-state');
  const processingState = container.querySelector('.voice-processing-state');
  const readyState = container.querySelector('.voice-ready-state');
  const readyRecordState = container.querySelector('.voice-ready-record-state');
  const reviewState = container.querySelector('.voice-review-state');
  const consentActions = container.querySelector('.voice-consent-actions');
  const declinedState = container.querySelector('.voice-declined-state');
  const btnRecord = container.querySelector('.voice-btn-record');
  const btnDecline = container.querySelector('.voice-btn-decline');
  const btnStartRecord = container.querySelector('.voice-btn-start-record');
  const btnCancelReady = container.querySelector('.voice-btn-cancel-ready');
  const previewTextarea = container.querySelector('.voice-transcription-preview');
  const btnAccept = container.querySelector('.voice-btn-accept');
  const btnRetry = container.querySelector('.voice-btn-retry');
  const btnNotAccept = container.querySelector('.voice-btn-not-accept');
  const metaCatBadge = container.querySelector('.voice-meta-cat-badge');
  const metaCatText = container.querySelector('.voice-meta-cat-text');
  const metaPurokBadge = container.querySelector('.voice-meta-purok-badge');
  const metaPurokText = container.querySelector('.voice-meta-purok-text');
  const metaEmgBadge = container.querySelector('.voice-meta-emg-badge');
  const fileInput = container.querySelector('.voice-file-input');
  const uploadLabel = container.querySelector('.voice-btn-upload');
  const btnDemo = container.querySelector('.voice-btn-demo');
  const btnStop = container.querySelector('.voice-btn-stop');
  const btnCancel = container.querySelector('.voice-btn-cancel');
  const btnReset = container.querySelector('.voice-btn-reset');
  const timerEl = container.querySelector('.voice-timer');
  const levelBar = container.querySelector('.voice-level-bar');
  const audioPreview = container.querySelector('.voice-audio-preview');
  const noticeCard = container.querySelector('.voice-notice-card');
  const noticeText = container.querySelector('.voice-notice-text');

  // Pending voice analysis state held before resident accepts
  let pendingVoiceData = null;
  let pendingVoiceBlob = null;

  // Prompter elements for resident simulated call
  const stageHeadline = container.querySelector('.voice-headline-text');
  const stageMessage = container.querySelector('.voice-stage-message');
  const detectPill = container.querySelector('.voice-speech-detect-pill');
  const detectText = container.querySelector('.voice-detect-text');
  const avatarOrb = container.querySelector('.voice-avatar-orb');
  const avatarIcon = container.querySelector('.voice-avatar-icon');
  const ttsToggle = container.querySelector('.voice-tts-toggle');
  const ttsLabel = container.querySelector('.voice-tts-label');

  let ttsEnabled = true;
  let speechRec = null;
  let consentMicStream = null;
  let consentAudioCtx = null;
  let consentAnalyser = null;
  let consentAnimFrame = null;
  const soundWaveContainer = container.querySelector('.voice-soundwave-container');
  const soundWaveBars = container.querySelectorAll('.vwave-bar');

  function startSoundWaveVisualizer(stream) {
    if (!soundWaveContainer) return;
    soundWaveContainer.style.display = 'flex';
    try {
      if (!consentAudioCtx) {
        consentAudioCtx = new (window.AudioContext || window.webkitAudioContext)();
      }
      if (consentAudioCtx.state === 'suspended') {
        consentAudioCtx.resume();
      }
      consentAnalyser = consentAudioCtx.createAnalyser();
      consentAnalyser.fftSize = 64;
      const source = consentAudioCtx.createMediaStreamSource(stream);
      source.connect(consentAnalyser);

      const bufferLength = consentAnalyser.frequencyBinCount;
      const dataArray = new Uint8Array(bufferLength);

      function renderWaves() {
        if (!consentAnalyser) return;
        consentAnalyser.getByteFrequencyData(dataArray);
        soundWaveBars.forEach((bar, idx) => {
          const val = dataArray[idx % bufferLength] || 0;
          const height = Math.max(4, Math.min(26, Math.round((val / 255) * 26) + 4));
          bar.style.height = `${height}px`;
        });
        consentAnimFrame = requestAnimationFrame(renderWaves);
      }
      renderWaves();
    } catch (e) {
      // Fallback CSS animation if Web Audio API stream access is restricted
      soundWaveBars.forEach((bar, i) => {
        bar.style.animation = `pulse 0.8s infinite alternate ${(i * 0.08)}s`;
      });
    }
  }

  function stopSoundWaveVisualizer() {
    if (soundWaveContainer) soundWaveContainer.style.display = 'none';
    if (consentAnimFrame) {
      cancelAnimationFrame(consentAnimFrame);
      consentAnimFrame = null;
    }
    if (consentMicStream) {
      consentMicStream.getTracks().forEach(t => t.stop());
      consentMicStream = null;
    }
    if (consentAudioCtx) {
      consentAudioCtx.close().catch(() => {});
      consentAudioCtx = null;
      consentAnalyser = null;
    }
    soundWaveBars.forEach(bar => {
      bar.style.height = '6px';
      bar.style.animation = 'none';
    });
  }

  function speakInstruction(text, onEndCallback = null) {
    if (!ttsEnabled || !window.speechSynthesis || origin !== 'resident') {
      if (typeof onEndCallback === 'function') onEndCallback();
      return;
    }
    try {
      window.speechSynthesis.cancel();
      const utter = new SpeechSynthesisUtterance(text);
      utter.rate = 1.0;
      utter.pitch = 1.0;
      if (typeof onEndCallback === 'function') {
        let called = false;
        utter.onend = () => {
          if (!called) {
            called = true;
            onEndCallback();
          }
        };
        utter.onerror = () => {
          if (!called) {
            called = true;
            onEndCallback();
          }
        };
        // Fallback timer if speech synthesis stalls or onend fails to fire in some browsers
        const wordCount = text.split(/\s+/).length;
        const estDurationMs = Math.max(2500, Math.round((wordCount / 2.5) * 1000));
        window.setTimeout(() => {
          if (!called) {
            called = true;
            onEndCallback();
          }
        }, estDurationMs);
      }
      window.speechSynthesis.speak(utter);
    } catch (e) {
      if (typeof onEndCallback === 'function') onEndCallback();
    }
  }

  function playTone() {
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(587.33, ctx.currentTime);
      osc.frequency.setValueAtTime(880, ctx.currentTime + 0.12);
      gain.gain.setValueAtTime(0.12, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.32);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + 0.32);
    } catch (e) {}
  }

  if (ttsToggle) {
    ttsToggle.addEventListener('click', () => {
      ttsEnabled = !ttsEnabled;
      if (ttsLabel) ttsLabel.textContent = `Voice guide: ${ttsEnabled ? 'ON' : 'OFF'}`;
      if (!ttsEnabled && window.speechSynthesis) window.speechSynthesis.cancel();
    });
  }

  function setPrompterStage(stage, headline, msg, showDetect = false, detectMsg = '') {
    if (stageHeadline) stageHeadline.textContent = headline;
    if (stageMessage) stageMessage.textContent = msg;
    if (detectPill) {
      detectPill.style.display = showDetect ? 'flex' : 'none';
      if (detectText && detectMsg) detectText.textContent = detectMsg;
    }
    if (avatarOrb) {
      if (stage === 'recording') {
        avatarOrb.style.background = 'linear-gradient(135deg, #e11d48, #f43f5e)';
        avatarOrb.style.boxShadow = '0 0 0 8px rgba(225,29,72,0.35)';
      } else if (stage === 'ready') {
        avatarOrb.style.background = 'linear-gradient(135deg, #059669, #10b981)';
        avatarOrb.style.boxShadow = '0 0 0 8px rgba(16,185,129,0.3)';
      } else {
        avatarOrb.style.background = 'linear-gradient(135deg, #1d4ed8, #2563eb)';
        avatarOrb.style.boxShadow = '0 0 0 6px rgba(37,99,235,0.25)';
      }
    }
  }

  async function startSpokenConsentListening() {
    if (origin !== 'resident') return;
    const SpeechRecClass = window.SpeechRecognition || window.webkitSpeechRecognition;

    // Start sound wave visualization by capturing audio stream
    if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
      try {
        if (!consentMicStream) {
          consentMicStream = await navigator.mediaDevices.getUserMedia({ audio: true });
        }
        startSoundWaveVisualizer(consentMicStream);
      } catch (e) {
        // If mic permission prompt is waiting or denied, display animated wave bars
        if (soundWaveContainer) soundWaveContainer.style.display = 'flex';
        soundWaveBars.forEach((bar, i) => {
          bar.style.animation = `pulse 0.8s infinite alternate ${(i * 0.08)}s`;
        });
      }
    } else {
      if (soundWaveContainer) soundWaveContainer.style.display = 'flex';
      soundWaveBars.forEach((bar, i) => {
        bar.style.animation = `pulse 0.8s infinite alternate ${(i * 0.08)}s`;
      });
    }

    if (!SpeechRecClass) {
      if (detectPill) detectPill.style.display = 'none';
      return;
    }

    try {
      if (speechRec) {
        try { speechRec.abort(); } catch (e) {}
      }
      speechRec = new SpeechRecClass();
      speechRec.lang = 'fil-PH';
      speechRec.continuous = false;
      speechRec.interimResults = false;

      speechRec.onresult = (event) => {
        if (!event.results || !event.results[0] || !event.results[0][0]) return;
        const transcript = event.results[0][0].transcript.trim().toLowerCase();
        handleSpokenConsent(transcript);
      };

      speechRec.onerror = () => {
        if (detectText) detectText.textContent = 'Speech not detected. Tap a button below.';
      };

      speechRec.start();
      if (detectPill) detectPill.style.display = 'flex';
    } catch (e) {
      if (detectPill) detectPill.style.display = 'none';
    }
  }

  function stopSpokenConsentListening() {
    if (speechRec) {
      try { speechRec.abort(); } catch (e) {}
      speechRec = null;
    }
    if (detectPill) detectPill.style.display = 'none';
    stopSoundWaveVisualizer();
  }

  function handleSpokenConsent(text) {
    const isAffirmative = /\b(yes|i agree|agree|proceed|accept|oo|sang-ayon|pumapayag|opo|mosugot|sugot|si|sí)\b/i.test(text);
    const isNegative = /\b(no|decline|cancel|stop|ayaw|hindi|dili|don't want)\b/i.test(text);

    if (isNegative) {
      triggerDeclineConsent();
    } else if (isAffirmative) {
      triggerAffirmativeConsent();
    } else {
      setPrompterStage(
        'consent',
        'Permission to Record',
        'Sorry, I could not understand your response. Please say Yes or No, or select an option on your screen.',
        false
      );
      stopSoundWaveVisualizer();
      speakInstruction('Sorry, I could not understand your response. Please say Yes or No, or select an option on your screen.', () => {
        setPrompterStage(
          'consent',
          'Permission to Record',
          'Sorry, I could not understand your response. Please say Yes or No, or select an option on your screen.',
          true,
          'Waiting for your Response (say "Yes" or "No")...'
        );
        startSpokenConsentListening();
      });
    }
  }

  function triggerAffirmativeConsent() {
    stopSpokenConsentListening();
    if (consentAtInput) {
      consentAtInput.value = new Date().toISOString();
    }
    if (origin === 'resident') {
      showState('ready_to_record');
      setPrompterStage(
        'ready_to_record',
        'Ready to Record',
        'Please press the button to start recording your concern.'
      );
      speakInstruction('Please press the button to start recording your concern.');
    } else {
      startRecording();
    }
  }

  function beginActiveRecording() {
    if (origin === 'resident') {
      showState('recording');
      setPrompterStage(
        'recording',
        'Recording your concern...',
        'Please describe your concern clearly. When finished, tap Stop & Transcribe.'
      );
      playTone();
      window.setTimeout(() => {
        startRecording();
      }, 300);
    } else {
      startRecording();
    }
  }

  function triggerDeclineConsent() {
    stopSpokenConsentListening();
    if (origin === 'resident') {
      showState('declined');
      setPrompterStage(
        'declined',
        'Session Ended',
        'Your concern will not be recorded. You may continue using the manual reporting form.'
      );
      speakInstruction('Your concern will not be recorded. You may continue using the manual reporting form.');
    }
  }

  // Consent checkbox integration (if attached externally)
  if (consentCheckboxId) {
    const consentCb = document.getElementById(consentCheckboxId);
    function syncConsentState() {
      if (!consentCb) return;
      const isGranted = consentCb.checked;
      if (btnRecord) {
        btnRecord.disabled = !isGranted;
        btnRecord.style.opacity = isGranted ? '1' : '0.5';
        btnRecord.style.cursor = isGranted ? 'pointer' : 'not-allowed';
      }
      if (fileInput) fileInput.disabled = !isGranted;
      if (uploadLabel) {
        uploadLabel.style.opacity = isGranted ? '1' : '0.5';
        uploadLabel.style.cursor = isGranted ? 'pointer' : 'not-allowed';
      }
      if (btnDemo) {
        btnDemo.disabled = !isGranted;
        btnDemo.style.opacity = isGranted ? '1' : '0.5';
        btnDemo.style.cursor = isGranted ? 'pointer' : 'not-allowed';
      }
    }
    if (consentCb) {
      consentCb.addEventListener('change', syncConsentState);
      syncConsentState();
    }
  }

  let mediaRecorder = null;
  let audioStream = null;
  let audioChunks = [];
  let timerInterval = null;
  let secondsElapsed = 0;
  let audioCtx = null;
  let analyser = null;
  let animFrame = null;

  function showState(state) {
    if (idleState) idleState.style.display = state === 'idle' ? 'flex' : 'none';
    if (consentActions) consentActions.style.display = state === 'consent' || state === 'idle' ? 'flex' : 'none';
    if (readyRecordState) readyRecordState.style.display = state === 'ready_to_record' ? 'block' : 'none';
    if (declinedState) declinedState.style.display = state === 'declined' ? 'block' : 'none';
    if (recordingState) recordingState.style.display = state === 'recording' ? 'flex' : 'none';
    if (processingState) processingState.style.display = state === 'processing' ? 'block' : 'none';
    if (reviewState) reviewState.style.display = state === 'review' ? 'block' : 'none';
    if (readyState) readyState.style.display = state === 'ready' ? 'block' : 'none';
  }

  function formatTime(sec) {
    const m = Math.floor(sec / 60).toString().padStart(2, '0');
    const s = (sec % 60).toString().padStart(2, '0');
    return `${m}:${s}`;
  }

  function stopAudioTracks() {
    if (audioStream) {
      audioStream.getTracks().forEach(t => t.stop());
      audioStream = null;
    }
    if (animFrame) {
      cancelAnimationFrame(animFrame);
      animFrame = null;
    }
    if (audioCtx) {
      audioCtx.close().catch(() => {});
      audioCtx = null;
    }
    if (timerInterval) {
      clearInterval(timerInterval);
      timerInterval = null;
    }
  }

  window.addEventListener('pagehide', stopAudioTracks);
  document.addEventListener('turbo:before-render', stopAudioTracks);

  async function startRecording() {
    try {
      audioStream = await navigator.mediaDevices.getUserMedia({ audio: true });
    } catch (err) {
      if (typeof window.showToast === 'function') {
        window.showToast('error', 'Microphone access was denied or is unavailable. Please allow microphone access or upload an audio file.');
      }
      showState('idle');
      return;
    }

    if (consentAtInput && !consentAtInput.value) {
      consentAtInput.value = new Date().toISOString();
    }

    audioChunks = [];
    secondsElapsed = 0;
    if (timerEl) timerEl.textContent = `00:00 / ${formatTime(maxSec)}`;
    if (levelBar) levelBar.style.width = '0%';

    try {
      audioCtx = new (window.AudioContext || window.webkitAudioContext)();
      analyser = audioCtx.createAnalyser();
      analyser.fftSize = 64;
      const sourceNode = audioCtx.createMediaStreamSource(audioStream);
      sourceNode.connect(analyser);

      const bufferLength = analyser.frequencyBinCount;
      const dataArray = new Uint8Array(bufferLength);

      function updateVolume() {
        if (!analyser) return;
        analyser.getByteFrequencyData(dataArray);
        let sum = 0;
        for (let i = 0; i < bufferLength; i++) {
          sum += dataArray[i];
        }
        const avg = sum / bufferLength;
        const pct = Math.min(100, Math.round((avg / 128) * 100));
        if (levelBar) levelBar.style.width = `${pct}%`;
        animFrame = requestAnimationFrame(updateVolume);
      }
      updateVolume();
    } catch (e) {}

    const mimeTypes = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'];
    let chosenMime = '';
    for (const m of mimeTypes) {
      if (MediaRecorder.isTypeSupported(m)) {
        chosenMime = m;
        break;
      }
    }

    mediaRecorder = chosenMime ? new MediaRecorder(audioStream, { mimeType: chosenMime }) : new MediaRecorder(audioStream);

    mediaRecorder.ondataavailable = (e) => {
      if (e.data && e.data.size > 0) audioChunks.push(e.data);
    };

    mediaRecorder.onstop = () => {
      const recordedBlob = new Blob(audioChunks, { type: mediaRecorder.mimeType || 'audio/webm' });
      stopAudioTracks();
      uploadAndTranscribe(recordedBlob, secondsElapsed);
    };

    mediaRecorder.start(250);
    showState('recording');

    timerInterval = setInterval(() => {
      secondsElapsed++;
      if (timerEl) timerEl.textContent = `${formatTime(secondsElapsed)} / ${formatTime(maxSec)}`;
      if (secondsElapsed >= maxSec) {
        stopRecording();
      }
    }, 1000);
  }

  function stopRecording() {
    if (mediaRecorder && mediaRecorder.state !== 'inactive') {
      mediaRecorder.stop();
    }
  }

  function cancelRecording() {
    stopAudioTracks();
    stopSpokenConsentListening();
    showState('idle');
    if (origin === 'resident') {
      setPrompterStage(
        'idle',
        'Welcome to the Voice Reporting Assistant',
        'With your permission, your concern will be recorded and processed by AI. Do you agree to proceed? Please say Yes or No, or select an option below.'
      );
    }
  }

  async function uploadAndTranscribe(blob, durationSec, mockScenario = null) {
    showState('processing');
    if (origin === 'resident') {
      setPrompterStage(
        'processing',
        'Processing with AI...',
        'Please wait while we transcribe and analyze your concern.'
      );
      speakInstruction('Thank you. Please wait while we process your concern.');
    }

    const formData = new FormData();
    const ext = (blob.type && blob.type.includes('mp4')) ? 'mp4' : 'webm';
    formData.append('audio', blob, 'recording.' + ext);
    if (durationSec) formData.append('duration_seconds', durationSec);

    const anonCb = document.getElementById('is_anonymous');
    if (anonCb && anonCb.checked) {
      formData.append('anonymous', '1');
    }
    if (mockScenario) {
      formData.append('mock_scenario', mockScenario);
    }

    try {
      const response = await fetch(endpointUrl, {
        method: 'POST',
        headers: {
          'X-CSRF-TOKEN': csrfToken,
          'Accept': 'application/json',
        },
        body: formData,
      });

      if (!response.ok) {
        const errorData = await response.json().catch(() => ({}));
        throw new Error(errorData.message || 'Analysis failed');
      }

      const data = await response.json();

      if (tokenInput) tokenInput.value = data.token || '';
      if (audioPreview) audioPreview.src = URL.createObjectURL(blob);

      if (origin === 'resident') {
        // Stage in review mode first; hold back auto-filling until resident clicks Accept
        pendingVoiceData = data;
        pendingVoiceBlob = blob;

        if (previewTextarea) {
          previewTextarea.value = (data.description || data.transcript || '').trim();
        }

        // Populate metadata badges
        if (metaCatBadge && metaCatText) {
          const catName = (data.suggested_category && data.suggested_category.name) ? data.suggested_category.name : (data.category || null);
          if (catName) {
            metaCatText.textContent = catName;
            metaCatBadge.style.display = 'inline-flex';
          } else {
            metaCatBadge.style.display = 'none';
          }
        }

        if (metaPurokBadge && metaPurokText) {
          const purokName = data.purok_name || (data.purok_id ? `Purok ${data.purok_id}` : null);
          if (purokName) {
            metaPurokText.textContent = purokName;
            metaPurokBadge.style.display = 'inline-flex';
          } else {
            metaPurokBadge.style.display = 'none';
          }
        }

        if (metaEmgBadge) {
          metaEmgBadge.style.display = data.emergency ? 'inline-flex' : 'none';
        }

        if (data.status === 'needs_verification' || data.status === 'failed' || data.unclear || data.is_unclear) {
          if (noticeCard) noticeCard.style.display = 'block';
          if (data.notice && noticeText) noticeText.textContent = data.notice;
        } else {
          if (noticeCard) noticeCard.style.display = 'none';
        }

        showState('review');
        setPrompterStage(
          'review',
          'Review Transcribed Concern',
          'Please review what was transcribed below. You can accept and use it in your report, retry recording, or cancel.'
        );
        speakInstruction('Please review what was transcribed.');
      } else {
        // Staff mode: fill directly
        const eventPayload = Object.assign({}, data, { blob: blob });
        window.dispatchEvent(new CustomEvent('voice-analyzed', { detail: eventPayload }));
        container.dispatchEvent(new CustomEvent('voice-analyzed', { bubbles: true, detail: eventPayload }));

        if (data.status === 'needs_verification' || data.status === 'failed' || data.unclear || data.is_unclear) {
          if (noticeCard) noticeCard.style.display = 'block';
          if (data.notice && noticeText) noticeText.textContent = data.notice;
          if (targetInput && (!targetInput.value || targetInput.value.trim() === '')) {
            targetInput.value = '(Voice recording attached — needs staff audio verification)';
            targetInput.dispatchEvent(new Event('input', { bubbles: true }));
          }
        } else {
          if (noticeCard) noticeCard.style.display = 'none';
          if (targetInput && data.description && (!targetInput.value || targetInput.value.trim() === '' || targetInput.dataset.aiFilled === 'true')) {
            targetInput.value = data.description;
            targetInput.dataset.aiFilled = 'true';
            targetInput.dispatchEvent(new Event('input', { bubbles: true }));
          } else if (targetInput && data.transcript && (!targetInput.value || targetInput.value.trim() === '')) {
            targetInput.value = data.transcript;
            targetInput.dispatchEvent(new Event('input', { bubbles: true }));
          }
        }

        showState('ready');
      }
    } catch (err) {
      if (typeof window.showToast === 'function') {
        window.showToast('error', 'Could not process audio: ' + err.message);
      }
      showState('idle');
    }
  }

  // Button Listeners
  if (btnRecord) {
    btnRecord.addEventListener('click', triggerAffirmativeConsent);
  }
  if (btnDecline) {
    btnDecline.addEventListener('click', triggerDeclineConsent);
  }
  if (btnStartRecord) {
    btnStartRecord.addEventListener('click', beginActiveRecording);
  }
  if (btnCancelReady) {
    btnCancelReady.addEventListener('click', cancelRecording);
  }

  // Accept transcription: fill form, dispatch voice-analyzed, and close modal
  if (btnAccept) {
    btnAccept.addEventListener('click', () => {
      if (!pendingVoiceData) return;
      const finalDesc = previewTextarea ? previewTextarea.value.trim() : '';
      const dataToApply = Object.assign({}, pendingVoiceData);
      if (finalDesc) {
        dataToApply.description = finalDesc;
      }
      const eventPayload = Object.assign({}, dataToApply, { blob: pendingVoiceBlob });

      // Dispatch event to fill form in create.blade.php
      window.dispatchEvent(new CustomEvent('voice-analyzed', { detail: eventPayload }));
      container.dispatchEvent(new CustomEvent('voice-analyzed', { bubbles: true, detail: eventPayload }));

      // Fallback targetInput fill if not caught by event
      if (targetInput && finalDesc && (!targetInput.value || targetInput.value.trim() === '' || targetInput.dataset.aiFilled === 'true')) {
        targetInput.value = finalDesc;
        targetInput.dataset.aiFilled = 'true';
        targetInput.dispatchEvent(new Event('input', { bubbles: true }));
      }

      showState('ready');
      if (typeof closeVoiceModal === 'function') {
        closeVoiceModal();
      } else {
        const modal = document.getElementById('voice-recorder-modal');
        if (modal) {
          if (typeof modal.close === 'function') modal.close();
          else modal.removeAttribute('open');
        }
      }
    });
  }

  // Retry recording: discard current transcription, do NOT touch form, return to ready-to-record state
  if (btnRetry) {
    btnRetry.addEventListener('click', () => {
      pendingVoiceData = null;
      pendingVoiceBlob = null;
      if (tokenInput) tokenInput.value = '';
      if (previewTextarea) previewTextarea.value = '';
      if (audioPreview) audioPreview.src = '';
      if (noticeCard) noticeCard.style.display = 'none';

      showState('ready_to_record');
      setPrompterStage(
        'ready_to_record',
        'Ready to Record',
        'Please press the button to start recording your concern.'
      );
      speakInstruction('Please press the button to start recording your concern.');
    });
  }

  // Not Accept: completely discard, reset token, leave form untouched, close modal
  if (btnNotAccept) {
    btnNotAccept.addEventListener('click', () => {
      pendingVoiceData = null;
      pendingVoiceBlob = null;
      if (tokenInput) tokenInput.value = '';
      if (previewTextarea) previewTextarea.value = '';
      if (audioPreview) audioPreview.src = '';
      if (noticeCard) noticeCard.style.display = 'none';

      window.dispatchEvent(new CustomEvent('voice-reset'));
      container.dispatchEvent(new CustomEvent('voice-reset', { bubbles: true }));
      showState('idle');

      if (typeof closeVoiceModal === 'function') {
        closeVoiceModal();
      } else {
        const modal = document.getElementById('voice-recorder-modal');
        if (modal) {
          if (typeof modal.close === 'function') modal.close();
          else modal.removeAttribute('open');
        }
      }
    });
  }

  if (btnStop) {
    btnStop.addEventListener('click', stopRecording);
  }
  if (btnCancel) {
    btnCancel.addEventListener('click', cancelRecording);
  }

  if (btnReset) {
    btnReset.addEventListener('click', () => {
      if (tokenInput) tokenInput.value = '';
      if (audioPreview) audioPreview.src = '';
      if (noticeCard) noticeCard.style.display = 'none';
      window.dispatchEvent(new CustomEvent('voice-reset'));
      container.dispatchEvent(new CustomEvent('voice-reset', { bubbles: true }));
      showState('idle');
      if (origin === 'resident') {
        stopSoundWaveVisualizer();
        setPrompterStage(
          'consent',
          'Permission to Record',
          'With your permission, your concern will be recorded and processed by AI. Do you agree to proceed? Please say Yes or No, or select an option below.',
          false
        );
        speakInstruction('With your permission, your concern will be recorded and processed by AI. Please say Yes or No, or select an option on your screen.', () => {
          setPrompterStage(
            'consent',
            'Permission to Record',
            'With your permission, your concern will be recorded and processed by AI. Do you agree to proceed? Please say Yes or No, or select an option below.',
            true,
            'Waiting for your Response (say "Yes" or "No")...'
          );
          startSpokenConsentListening();
        });
      }
    });
  }

  if (fileInput) {
    fileInput.addEventListener('change', (e) => {
      const file = e.target.files && e.target.files[0];
      if (!file) return;
      if (consentAtInput && !consentAtInput.value) {
        consentAtInput.value = new Date().toISOString();
      }
      uploadAndTranscribe(file, 10);
    });
  }

  let demoIndex = 0;
  const demoScenarios = ['full', 'partial', 'no_contact', 'emergency', 'unclear'];

  if (btnDemo) {
    btnDemo.addEventListener('click', () => {
      const mockWav = new Uint8Array([82,73,70,70,36,0,0,0,87,65,86,69,102,109,116,32,16,0,0,0,1,0,1,0,68,172,0,0,136,88,1,0,2,0,16,0,100,97,116,97,0,0,0,0]);
      const blob = new Blob([mockWav], { type: 'audio/wav' });
      const scenario = demoScenarios[demoIndex % demoScenarios.length];
      demoIndex++;
      if (consentAtInput && !consentAtInput.value) {
        consentAtInput.value = new Date().toISOString();
      }
      uploadAndTranscribe(blob, 15, scenario);
    });
  }

  // Auto-init for resident modal
  window.addEventListener('voice-modal-opened', () => {
    if (origin === 'resident' && (!tokenInput || !tokenInput.value)) {
      showState('idle');
      stopSoundWaveVisualizer();
      setPrompterStage(
        'consent',
        'Permission to Record',
        'Welcome to the Barangay Calarian Voice Reporting Assistant. This is an automated reporting service. With your permission, your concern will be recorded and processed by AI.',
        false
      );

      // Play introductory and consent instruction first
      speakInstruction('Welcome to the Barangay Calarian Voice Reporting Assistant. This is an automated reporting service, not a live call. With your permission, your concern will be recorded and processed by AI. Please say Yes or No, or select an option on your screen.', () => {
        // Once the prompt finishes speaking, open the voice recorder to listen for Yes/No, show sound waves, and display "Waiting for your Response"
        setPrompterStage(
          'consent',
          'Permission to Record',
          'With your permission, your concern will be recorded and processed by AI. Do you agree to proceed? Please say Yes or No, or select an option below.',
          true,
          'Waiting for your Response (say "Yes" or "No")...'
        );
        startSpokenConsentListening();
      });
    }
  });

  window.addEventListener('voice-modal-closed', () => {
    stopSpokenConsentListening();
    if (window.speechSynthesis) window.speechSynthesis.cancel();
  });
})();
</script>
