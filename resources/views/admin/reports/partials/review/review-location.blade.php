        @php
          $assignmentEvidence = $assignmentEvidence ?? false;
          $photoRoute = $assignmentEvidence ? 'assignments.photos.show' : 'admin.reports.photos.show';
          $legacyPhotoRoute = $assignmentEvidence ? 'assignments.photo' : 'admin.reports.photo';
          if ($assignmentEvidence) {
              $residentPurok = $report->residentPurok ?? ($report->reviewed_at === null ? $report->purok : null);
              $residentLandmark = $report->resident_landmark ?? ($report->reviewed_at === null ? $report->landmark : null);
              $googleMapsUrl = $report->lat !== null && $report->lng !== null
                  ? 'https://www.google.com/maps/search/?api=1&query='.$report->lat.','.$report->lng
                  : null;
          }
        @endphp
        {{-- Photo & Location Section --}}
        <div class="pt-3 border-t border-slate-100">
          <span class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2">Photo &amp; Location</span>
          <div @class(['grid gap-3', 'grid-cols-1 sm:grid-cols-2' => $assignmentEvidence, 'grid-cols-2' => !$assignmentEvidence])>
            <div>
              @if($report->photos->isNotEmpty())
                @php $firstPhoto = $report->photos->first(); @endphp
                <div class="relative group">
                  @if($assignmentEvidence)<a href="{{ route($photoRoute, [$report, $firstPhoto]) }}" target="_blank" rel="noopener" class="block">@endif
                  <img src="{{ route($photoRoute, [$report, $firstPhoto]) }}"
                       alt="Resident report photo"
                       data-lightbox-src="{{ route($photoRoute, [$report, $firstPhoto]) }}"
                       class="rounded-xl object-cover h-36 w-full cursor-zoom-in border border-slate-200">
                  @if($assignmentEvidence)</a>@endif
                  @if($report->photos->count() > 1)
                    <span class="absolute bottom-1.5 left-1.5 rounded-md bg-slate-900/75 text-white text-[10px] font-bold px-2 py-0.5">
                      +{{ $report->photos->count() - 1 }} more
                    </span>
                  @endif
                </div>
                @if($report->photos->count() > 1)
                  <div class="flex gap-1.5 mt-1.5 overflow-x-auto">
                    @foreach($report->photos->skip(1) as $extraPhoto)
                      @if($assignmentEvidence)<a href="{{ route($photoRoute, [$report, $extraPhoto]) }}" target="_blank" rel="noopener" class="shrink-0">@endif
                      <img src="{{ route($photoRoute, [$report, $extraPhoto]) }}"
                           alt="Additional resident report photo"
                           data-lightbox-src="{{ route($photoRoute, [$report, $extraPhoto]) }}"
                           class="h-10 w-10 rounded-lg object-cover cursor-zoom-in border border-slate-200 flex-shrink-0">
                      @if($assignmentEvidence)</a>@endif
                    @endforeach
                  </div>
                @endif
              @elseif($report->photo_path)
                @if($assignmentEvidence)<a href="{{ route($legacyPhotoRoute, $report) }}" target="_blank" rel="noopener" class="block">@endif
                <img src="{{ route($legacyPhotoRoute, $report) }}"
                     alt="Resident report photo"
                     data-lightbox-src="{{ route($legacyPhotoRoute, $report) }}"
                     class="rounded-xl object-cover h-36 w-full cursor-zoom-in border border-slate-200">
                @if($assignmentEvidence)</a>@endif
              @else
                <div class="h-36 rounded-xl border border-dashed border-slate-200 bg-slate-50 flex items-center justify-center text-xs text-slate-400 italic text-center px-2">
                  No photo attached
                </div>
              @endif
            </div>

            <div>
              @if($report->lat !== null && $report->lng !== null)
                <div id="report-location-map" class="relative z-0 isolate h-52 rounded-xl overflow-hidden border border-slate-200"
                     data-lat="{{ $report->lat }}" data-lng="{{ $report->lng }}"
                     data-boundaries-url="{{ route('api.purok-boundaries') }}"
                     data-detection-url="{{ route('api.detect-location') }}"
                     role="img" aria-label="Map showing the reported location"></div>
              @else
                <div class="h-36 rounded-xl border border-dashed border-slate-200 bg-slate-50 flex items-center justify-center text-xs text-slate-400 italic text-center px-2">
                  No map pin shared
                </div>
              @endif
            </div>
          </div>

          <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
            <div>
              <strong>Purok:</strong>
              @if($report->lat !== null && $report->lng !== null)
                <span>{{ $residentPurok?->name ?? ($assignmentEvidence ? 'Not recorded' : 'Outside provisional boundary') }} <span class="text-slate-400 font-normal">(from pin)</span></span>
              @elseif($residentPurok)
                <span>{{ $residentPurok->name }}</span>
              @else
                <span class="italic text-slate-400">Not provided</span>
              @endif
              <span class="mx-1 text-slate-300">·</span>
              <strong>Landmark:</strong>
              @if(trim((string) $residentLandmark) !== '')
                <span>{{ $residentLandmark }}</span>
              @else
                <span class="italic text-slate-400">Not provided</span>
              @endif
              @if($assignmentEvidence && filled($report->landmark) && $report->landmark !== $residentLandmark)
                <div><strong>Reviewed landmark:</strong> {{ $report->landmark }}</div>
              @endif
            </div>
            @if($report->lat !== null && $report->lng !== null)
              <div class="mt-1.5 text-[11px] text-slate-500">
                <span class="font-semibold text-slate-600">Original resident-submitted incident coordinates:</span>
                <span class="font-mono text-slate-700">{{ number_format($report->lat, 6) }}, {{ number_format($report->lng, 6) }}</span>
              </div>
            @else
              <div class="mt-1.5 text-[11px] text-slate-400 italic">
                No GPS coordinates submitted by resident.
              </div>
            @endif
            @if($googleMapsUrl)
              <a href="{{ $googleMapsUrl }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline font-semibold inline-flex items-center gap-1">
                Open in Google Maps <i class="fa-solid fa-arrow-up-right-from-square text-[10px]" aria-hidden="true"></i>
              </a>
            @endif
          </div>

          @unless($assignmentEvidence)
          {{-- Outside Incident Jurisdiction / Assist Assessment --}}
          @php
            $isIncidentOutside = ($report->lat !== null && $report->lng !== null && ($report->purok_id === null || !$report->purok));
            $isCalarianResident = filled($report->resident_purok_id) || filled($report->resident_address) || filled($report->user?->purok_id);
            $residentPurokName = $report->residentPurok?->name ?? ($report->user?->purok?->name ?? 'Barangay Calarian');
          @endphp

          @if($isIncidentOutside && $isCalarianResident)
            <div class="mt-3 rounded-xl border border-blue-200 bg-gradient-to-r from-blue-50 to-indigo-50/60 p-3.5 text-xs text-slate-800 shadow-sm">
              <div class="flex items-start gap-2.5">
                <div class="mt-0.5 flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-lg bg-blue-600 text-white shadow-xs">
                  <i class="fa-solid fa-compass" aria-hidden="true"></i>
                </div>
                <div class="flex-1">
                  <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold text-blue-950 uppercase tracking-wide text-[11px]">
                      Jurisdiction Assessment: Calarian Resident with Outside Incident
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-semibold text-blue-800">
                      <i class="fa-solid fa-house-user text-[9px]"></i> Resident of {{ $residentPurokName }}
                    </span>
                  </div>
                  <p class="mt-1 text-slate-600 leading-relaxed text-[12px]">
                    The reporter resides within Calarian ({{ $residentPurokName }}), but the incident location pin is outside Calarian's territorial jurisdiction. Under barangay operational guidelines, provide courtesy assistance or endorsement to the competent external authority rather than outright rejecting the report.
                  </p>
                  <div class="mt-2.5 flex flex-wrap items-center gap-2">
                    <a href="#referral-form" class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3 py-1.5 font-semibold text-white shadow-xs hover:bg-blue-700 transition">
                      <i class="fa-solid fa-paper-plane text-[11px]"></i>
                      <span>Refer to External Agency (Step 2)</span>
                    </a>
                    <span class="text-[11px] text-slate-500">
                      Recommendation: Endorse to PNP, City Hall, or the adjacent barangay with jurisdiction.
                    </span>
                  </div>
                </div>
              </div>
            </div>
          @endif
          @endunless
        </div>
