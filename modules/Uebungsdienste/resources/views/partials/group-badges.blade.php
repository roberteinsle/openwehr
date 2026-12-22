{{-- The Abteilungen a Dienst concerns, in their colours; expects $service and $groups (all Abteilungen) --}}
@foreach($groups->only($service->groupIds()) as $badge)<span class="inline-block rounded px-1.5 text-xs font-semibold" style="{{ $badge->badgeStyle() }}">{{ $badge->name }}</span>@endforeach
@if($service->isForEveryone())<span class="inline-block rounded border-2 border-gray-300 bg-gray-100 px-1.5 text-xs font-semibold text-gray-700">Ganze Wehr</span>@endif
