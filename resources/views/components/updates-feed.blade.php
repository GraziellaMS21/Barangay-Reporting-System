@props(['entries', 'actor', 'source', 'showInternal' => false])
                <div class="bg-white rounded-xl p-3 border border-indigo-100 shadow-xs space-y-2">
                  <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-800">{{ $actor }} Updates &amp; Actions Log</span>
                    <span class="text-[10px] text-slate-400">Live feed from {{ $source }}</span>
                  </div>
                  @if($entries->isEmpty())
                    <p class="text-xs text-slate-400 italic py-2">No updates recorded by the {{ strtolower($actor) }} yet.</p>
                  @else
                    <div class="space-y-2 max-h-48 overflow-y-auto">
                      @foreach($entries as $update)
                        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 text-xs">
                          <div class="flex items-center justify-between text-slate-500 mb-1">
                            <span class="font-semibold text-slate-800">{{ $update->user?->name ?? $actor }}</span>
                            <span>{{ $update->created_at->format('M d, Y h:i A') }}</span>
                          </div>
                          <p class="text-slate-700 m-0 whitespace-pre-line">{{ $update->note ?? ($showInternal ? ($update->internal_note ?? $update->update_title) : null) }}</p>
                          @if($update->visible_to_resident)
                            <span class="inline-block mt-1 text-[10px] font-semibold text-emerald-700">✓ Visible to resident</span>
                          @elseif($showInternal)
                            <span class="inline-block mt-1 text-[10px] font-semibold text-slate-600">Internal only</span>
                          @endif
                        </div>
                      @endforeach
                    </div>
                  @endif
                </div>

