# FC1 — Resident Portal

> Back to [Overview](00_OVERVIEW.md) · Follow the [Mandatory Protocol](00_OVERVIEW.md#mandatory-protocol-for-every-fc-task) for every task.

**Related:** TR2, TR9 · Part 1
**Goal:** Residents can report, track and interact with concerns, with or without AI.

**Expected workflow:**
Manual / AI-assisted / Voice input → Step 1: Issue Details → Step 2: Location → Step 3: Photo, Contact and Submit → Successful submission → Secure tracking → Clarification, confirmation or dispute.

## FC1 task overview

| Task | Description | Status |
|---|---|---|
| FC1.1 | Resident tracking security | **Completed** |
| FC1.1-R2 | Historical resident access recovery | Deferred unless live residents are affected |
| FC1.1-R3 | Staff-entered phone report access keys | Deferred |
| FC1.2-UI | AI Assistance and Voice Reporting interface improvements | **Completed** |
| FC1.2 | AI Assistance and Voice Reporting functionality | **Completed** |
| FC1.3 | Location detection and three-step reporting form | **Completed** |
| FC1.4 | Concern and complaint submission verification | **Completed** |

---

## FC1.1 — Resident tracking security

**Status: Completed.**

- New online submissions use a private random 256-bit access key, separate from the staff reference. Public references no longer authorize resident actions.
- Public map and nearby suggestions no longer expose tracking credentials. Guest and anonymous reporting remain supported.
- Reported focused verification: 72 tests passed (513 assertions); targeted Pint and diff check passed.

**Limitations to remember**

- Historical records are preserved, but safe key reissue is **not implemented**. Do not restore insecure legacy authorization. Recovery is required before deployment if live residents are affected (FC1.1-R2).
- Staff-entered phone reports remain staff-managed (FC1.1-R3). Website voice reporting uses normal online submission and should receive the same private key.

---

## FC1.2 — AI Assistance and Voice Reporting

**Status:** Planned
**Related roadmap:** TR2 — Resident Reporting Workflow
**Scope:** Resident Side — Report a Concern, Step 1: Issue Details

**Objective:** Improve the existing AI Assistance and make Voice Reporting a guided, consent-based voice session that feeds into the **same** resident reporting form. Both features complement each other instead of operating as separate workflows.

**Direction:** We are *not* building a conversational AI agent or an actual telephone service. We are making the existing features more functional, accessible and integrated. AI-generated interactive follow-up questions are **deferred**.

### 1. General design principle

Residents have three ways to complete Issue Details:

| Manual reporting | AI-assisted reporting | Voice reporting |
|---|---|---|
| Without AI | Typed description | Spoken description |

All three lead to the **same Issue Details form** (description, category, additional details, emergency indicator) → resident reviews → continue to Step 2. There is only **one** resident concern submission workflow, regardless of how the information is provided.

### 2. Task breakdown

Do FC1.2-UI first, then FC1.2.1 → FC1.2.6. **Documentation synchronization is mandatory within every task**, not postponed until FC1.2.6.

| Task | Title | Main objective | Status |
|---|---|---|---|
| FC1.2-UI | Step 1 and voice modal UI | Rearrange Step 1 and redesign the Voice Reporting modal (UI only) | **Completed** |
| FC1.2.1 | Existing implementation inspection | Inspect AI Assistance, voice recording, transcription, extraction and prefill logic | **Completed** |
| FC1.2.2 | AI Assistance improvements | Improve interpretation, classification presentation, suggestion handling and fallback | **Completed** |
| FC1.2.3 | Simulated voice call experience | Introduce guided voice session, automated instructions and call-like interface | **Completed** |
| FC1.2.4 | Voice consent detection | Implement supported spoken consent, manual fallback and recording safeguards | **Completed** |
| FC1.2.5 | Voice field population and AI integration | Verify and correct transcription, field extraction, prefill and shared AI Assistance | **Completed** |
| FC1.2.6 | Functional verification | Verify manual, typed AI-assisted and voice reporting workflows | **Completed** |

### 3. FC1.2-UI — scope (UI only)

**Step 1 order:** voice entry → description → optional category → AI Assistance → existing category questions → emergency indicator → existing optional details → navigation.

The description receives more emphasis than category selection, since AI is meant to lessen the burden of choosing a category.

**Changes**

- Rename the AI summary to **"Here's what we understood"**. Keep the original description, suggested concern type/category, and Accept/Dismiss. Hide numerical confidence on the resident UI only (it may remain for staff as advisory metadata).
- Keep existing helpful details as advisory text; predefined questions stay functional.
- Rename **Quick Report by Voice** to **Voice Reporting Assistant**, with the subtitle *"Report your concern through an automated voice session."* This avoids misleading residents into thinking they are calling a barangay officer.
- Redesign the voice modal as a call-inspired Voice Reporting Assistant: clear "simulated session" labeling, navy styling, and the existing consent, recording, upload, demo and review controls.

**Must NOT change**

- Bindings, validation, form state, backend behavior.
- No fake AI results, no prototype availability controls, no new consent recognition.
- Steps 2–3 (final photo placement belongs to FC1.3).

### 4. AI Assistance improvements (FC1.2.2)

**4.1 Retain the AI interpretation.** It is useful because residents may write in English, Filipino, Bisaya, Chavacano or mixed languages. It helps residents verify the AI understood them, helps personnel read multilingual descriptions, and gives a concise overview during Concern Intake. It must never replace the original description or add unconfirmed information.

Planned improvements:

- Rename the AI summary to **Here's what we understood**.
- Preserve the original resident description.
- Let residents review the AI interpretation.
- Retain suggested concern type and category, plus **Accept Suggestion** and **Dismiss**.
- Remove the numerical AI confidence percentage from the resident-facing interface.
- Accepting an AI suggestion must not overwrite unrelated resident-entered information.
- Editing the description invalidates outdated AI analysis.

AI remains advisory. It must not automatically determine the official classification or create a Blotter, Complaint or Barangay Case.

**4.2 Retain predefined category questions.** They provide reliable functionality without AI (e.g., Flooding → "Is the water still there now?" and "Are homes or people affected?", each Yes / No / Not sure). They must work whether the category was chosen manually or accepted from an AI recommendation. All additional questions are optional.

**4.3 AI availability and fallback**

| Scenario | Expected behavior |
|---|---|
| AI available | Resident can analyze the concern |
| AI unavailable | Resident can continue manually |
| AI skipped | Normal reporting remains available |
| AI suggests incorrect category | Resident can select the correct category |
| Category not listed | Resident can select Other or leave it unspecified |
| AI request fails | Existing form data remains intact |

The resident must never be prevented from submitting a concern simply because Gemini is unavailable. Emergency handling is independent of AI.

**4.4 Deferred AI enhancements (not part of FC1.2)**

| Enhancement | Decision |
|---|---|
| AI-generated Yes/No questions | Deferred |
| AI-generated multiple-choice questions | Deferred |
| Dynamic follow-up conversations | Deferred |
| Combining rule-based and AI-generated questions | Deferred |
| Semantic question deduplication | Deferred |
| Spoken AI follow-up questions | Deferred |

The existing **"Helpful details you may want to add"** section stays as optional advisory text; do not expand it into an interactive questionnaire during this stage.

### 5. Voice Reporting improvements (FC1.2.3–FC1.2.4)

**5.1 Simulated voice calling experience.** A website-based automated voice session. It is **not** a real telephone call or a live conversation with barangay personnel. It enhances the existing Voice Reporting with automated instructions, consent detection and guided recording.

**Session stages**

| # | Stage | What happens |
|---|---|---|
| 1 | Start voice session | Resident opens the Voice Reporting Assistant |
| 2 | Automated welcome | System introduces itself and explains the service |
| 3 | Privacy disclosure | System explains recording and AI processing |
| 4 | Consent request | Resident responds verbally or through buttons |
| 5 | Voice recording | Begins **only after explicit consent** |
| 6 | Audio processing | Existing Gemini integration transcribes and extracts information |
| 7 | Review and prefill | Resident reviews the transcription and applicable fields |
| 8 | Return to Issue Details | Resident continues in the same reporting form |

**5.2 Automated voice instructions** (also shown as on-screen text for accessibility)

| Stage | Automated message |
|---|---|
| Welcome | Welcome to the Barangay Calarian Voice Reporting Assistant. |
| Disclosure | This is an automated reporting service, not a live call with barangay personnel. |
| Consent | With your permission, your concern will be recorded and processed by AI. Do you agree to proceed? Please say Yes or No. |
| Ready to Record | Please press the button to start recording your concern. |
| Recording Active | Please describe your concern clearly. When finished, tap Stop & Transcribe. |
| Declined | Your concern will not be recorded. You may continue using the manual reporting form. |
| Unclear | Sorry, I could not understand your response. Please say Yes or No, or select an option on your screen. |
| Finished | Thank you. Please wait while we process your concern. |
| Review | Please review what was transcribed below. You can accept and use it in your report, retry recording, or cancel. |

Wording note: uses "with your permission" rather than "this is being recorded". When consent is given, prompt states: *"Please press the button to start recording your concern."*
Before auto-filling the "What is your Concern" (`#description`) and related form fields, a spacious modal review screen renders showing the transcribed text, detected category/purok/emergency badges, and audio preview. The resident can:
- **Accept & Fill Form**: Applies transcribed/edited text into the form, emits `voice-analyzed`, and closes the modal.
- **Retry**: Discards current transcription without touching the form and returns to the "Ready to Record" stage.
- **Not Accept**: Completely cancels the recording, leaves form fields untouched, and closes the modal.

**5.3 Spoken consent detection and audio feedback**

Investigate browser speech recognition plus rule-based consent detection. A Gemini request is **not** needed just to detect Yes/No if reliable browser recognition exists.
- **Instruction First**: When the modal opens, the introductory and consent instructions play completely first before activating microphone listening for Yes/No (`speakInstruction` invokes callback upon completion).
- **Delayed "Waiting for your Response"**: The status indicator and recognition trigger only after the spoken instruction completes stating *"Please say Yes or No, or select an option on your screen."*
- **Live Sound Wave Visualizer**: Displays an active frequency wave (`.voice-soundwave-container`) powered by Web Audio API `createAnalyser` during listening to visually demonstrate to the resident that the system is actively picking up sound from their microphone.

| Consent result | System decision |
|---|---|
| Yes | Start recording |
| No | End session |
| Unclear | Retry or use buttons |

| Detected response | System decision |
|---|---|
| "Yes, I agree" | Proceed |
| "No, I don't agree" | Stop |
| "I'm not sure" | Ask again |
| "Yes, but I don't want to be recorded" | Do not proceed |
| Silence | Ask again or show buttons |
| Unrecognized language | Show manual consent buttons |
| Microphone permission denied | Offer manual reporting |

Rules:

- **Unclear consent must never be interpreted as agreement.** Recognize *explicit* consent, not just the word "yes".
- **Manual consent buttons must always remain available**, because speech recognition may not work on every browser, device or language (especially Chavacano and mixed-language responses).
- Disclose temporary microphone processing needed to recognize consent. Some browser speech recognition may process speech through an external service; account for this in the privacy disclosure.
- Do not retain or submit the consent audio as part of the concern recording.

Illustrative phrases (must be validated with native speakers and real speech-recognition results):

| Language | Affirmative | Negative |
|---|---|---|
| English | Yes, I agree | No, I decline |
| Filipino | Oo, pumapayag ako | Hindi, ayaw ko |
| Bisaya | Oo, mosugot ko | Dili |
| Chavacano | Sí | No |

**5.4 Technologies (reuse existing Laravel, Blade, JavaScript and Gemini stack)**

| Technology | Purpose |
|---|---|
| SpeechSynthesis API | Plays automated welcome and consent instructions |
| SpeechRecognition API | Attempts to recognize spoken consent |
| Rule-based consent logic | Accepts explicit consent, rejects ambiguous responses |
| MediaRecorder API | Records the concern after consent is granted |
| Existing Laravel voice endpoint | Receives and validates the audio recording |
| Existing Gemini integration | Transcribes and analyzes the concern |
| Resident reporting form | Shows editable transcription and AI Assistance |

No Twilio, telephone number, SIP server or telephony integration is needed.

**5.5 Voice fallback behavior**

| Failure scenario | Fallback behavior |
|---|---|
| Automated voice playback unavailable | Display written instructions |
| Speech recognition unavailable | Manual consent buttons |
| Spoken consent unclear | Repeat instruction or use buttons |
| Microphone unavailable | Upload audio with explicit consent, or type the concern |
| Gemini unavailable | Allow manual reporting without losing entered information |
| Transcription incorrect | Allow resident to edit |
| AI classification incorrect | Allow manual category selection |
| Resident declines consent | End session and return to manual reporting |
| Resident cancels recording | Discard unsubmitted recording |

**5.6 Retain from the original implementation**

- Maximum recording duration of **120 seconds**.
- Audio file upload (**Upload audio file** stays as an alternative).
- Gemini voice analysis integration.
- Editable transcription.
- Multilingual reporting support.
- Anonymous reporting option, with the warning that typing is preferable for residents who want strict anonymity (a voice recording can contain identifying information).
- Privacy and consent safeguards.
- Existing form prefill functionality.
- **Load demo sample** may stay for development and demos, but must be clearly labeled as simulated data and must not accidentally create a real concern.

### 6. Voice recording and field population (FC1.2.5)

This is one of the most important verification requirements. Inspect whether the existing voice feature correctly extracts what the resident said and fills the right fields.

Example: the resident says *"There is flooding near the main road. The water is still there, and several houses are affected. People cannot pass through."* The system should suggest Flooding, populate the description, suggest answers to the category questions, and show the interpretation *"Floodwater remains on the main road, affects nearby homes, and prevents people from passing through"* — all subject to resident review.

| Field | Expected behavior |
|---|---|
| Concern description | Populate using the transcription |
| Suggested concern type | Extract using AI analysis |
| Category | Suggest or prefill for resident review |
| AI interpretation | Generate from the spoken description |
| Predefined category questions | Prefill answers when explicitly supported by the recording |
| Landmark | Carry over if explicitly mentioned and supported by the existing form |
| Emergency indicator | Highlight possible danger for resident review |
| GPS coordinates | **Never invent**; use actual location detection |
| Purok | Verify through existing GIS or manual selection |
| Contact information | **Never invent or infer** |

Rules:

- If the resident only says "There is flooding on the road", do **not** assume houses are affected. Unknown information stays unanswered.
- All prefilled fields stay editable.
- **Verification required:** it is not yet established that the existing voice endpoint supports all these mappings. Inspect its actual response structure and frontend prefill logic before adding anything new.

### 7. Shared AI Assistance (FC1.2.5)

Do **not** create a separate AI assistant for Voice Reporting. Typed and spoken concerns feed the same flow:

Typed description *or* Consent → Record → Transcribe → Concern description field → Shared AI Assistance (interpretation, classification, category suggestion, existing advisory details) → Existing category questions (prefill supported answers or manual input) → Resident reviews and continues.

- If the voice endpoint already returns transcription, interpretation and classification, **reuse those valid results**. Do not make an unnecessary second Gemini request.
- If the resident edits the transcribed description, they can re-analyze it with the same **Analyze Concern** button used by typed reporting.
- Preserve the existing description-only AI request contract unless a change is explicitly approved.

### 8. FC1.2 acceptance checklist (24/24 - Completed)

**AI Assistance and manual reporting**
- [x] Manual reporting works without AI.
- [x] Typed descriptions can be analyzed.
- [x] AI interpretation is displayed without replacing the original description.
- [x] AI category suggestions can be accepted or dismissed.
- [x] Predefined category questions remain functional.
- [x] AI failure does not prevent reporting.

**Voice session and consent**
- [x] Voice session provides automated instructions.
- [x] Spoken affirmative consent is recognized on supported browsers.
- [x] Negative consent ends the session.
- [x] Unclear consent does not start recording.
- [x] Manual consent buttons work.
- [x] Microphone failure has a fallback.

**Recording, transcription and prefill**
- [x] Voice recording respects the duration limit.
- [x] Gemini transcription works.
- [x] Transcription remains editable.
- [x] Voice reporting populates applicable fields accurately.
- [x] Unknown information is not fabricated.
- [x] Voice results integrate with the existing AI Assistance section.
- [x] Unnecessary duplicate AI requests are avoided.
- [x] Existing audio upload remains functional.
- [x] Demo samples are clearly identified.

**Completion**
- [x] Residents can continue to Step 2.
- [x] Staff receive original descriptions and relevant extracted information.
- [x] Affected documentation is synchronized.

### 9. Scope boundaries

| Included in FC1.2 | Deferred |
|---|---|
| AI interpretation improvements | Interactive AI follow-up questions |
| AI classification suggestions | AI-generated questionnaires |
| Existing category questions | Question deduplication engine |
| Automated voice instructions | Spoken follow-up questions |
| Simulated voice calling | Multi-turn voice conversations |
| Spoken consent detection | Real telephone calls |
| Manual consent fallback | Live barangay operator calls |
| Voice transcription | Telephony infrastructure |
| Automatic field population | Continuous conversational AI |
| Shared AI Assistance | |
| Functional testing | |
| Documentation updates | |

### 10. Documentation requirements

When FC1.2 begins, incorporate these decisions into the existing documentation.

| Document | Required update |
|---|---|
| Master Specification | Revised AI Assistance and Voice Reporting requirements |
| `PROJECT.md` | Shared typed and voice reporting workflow |
| `CURRENT-STATE.md` | Actual implementation and verification status |
| `TASKS.md` | FC1.2 subtasks and deferred enhancements |
| `API.md` | Voice analysis and AI response contracts, if changed |
| `DATABASE.md` | Any necessary data structure changes |
| `TESTING.md` | Consent, transcription, prefill, fallback and regression tests |
| `AGENTS.md` | Maintain continuous documentation synchronization protocol |

Preserve the original TR roadmap and clearly distinguish approved requirements, planned improvements, implemented functionality and deferred features.

---

## FC1.3 — Location and three-step form

| Subtask | Action | Scope and acceptance target |
|---|---|---|
| FC1.3.1 | Inspect existing location and form state | Trace GPS, map pin, reverse geocoding, boundary checks and step navigation. |
| FC1.3.2 | Location detection and display | Verify Calarian, city, Purok and coordinates; distinguish detected vs manually selected values. |
| FC1.3.3 | Boundary and fallback handling | Verify inside/outside, ambiguous, missing GIS and denied GPS cases; allow staff review rather than automatic rejection. |
| FC1.3.4 | Three-step form alignment | Align Step 2 with location and Step 3 with optional photo/contact/submission; preserve validation and state. |
| FC1.3.5 | Location acceptance | Test pin changes, stale responses, server revalidation, mobile and EN/FIL; label provisional data. |

## FC1.4 — Concern and complaint submission verification

| Subtask | Action | Scope and acceptance target |
|---|---|---|
| FC1.4.1 | Concern submission | Verify manual, AI and voice paths, optional attachments/contact, consent, anonymous submission and duplicate-submit prevention. |
| FC1.4.2 | Receipt and notifications | Verify private key delivery, tracking, queued AI and notification failure handling. |
| FC1.4.3 | Online complaint entry | Verify separate complaint form, validation, privacy and staff intake destination. **Do not auto-create cases.** |
| FC1.4.4 | Submission acceptance | Trace persisted fields, source/provenance, staff visibility and secure receipt; test failures and retries. |
