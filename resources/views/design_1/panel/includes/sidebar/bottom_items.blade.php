@php
if ($authUser->isUser() || $authUser->isStudent()) {
    $pinnedSections = ['support']; // Students/Users: only Support pinned at bottom
} else {
    $pinnedSections = array_merge(($authUser->isAdmin() || $authUser->isTeacher()) ? [] : ['communications'], ['support']);
}
@endphp
@foreach(\App\Mixins\Panel\SidebarItems::getItems() as $sidebarSection => $sidebarMenus)
    @if(!in_array($sidebarSection, $pinnedSections)) @continue @endif
    @if(!empty($sidebarMenus) and count($sidebarMenus))
        <div class="mt-16">
            @if($sidebarSection !== 'support')
            <span class="sidebar-section-title d-block font-12 font-weight-bold text-dark text-uppercase pl-32 pr-20 mb-8">{{ trans("update.{$sidebarSection}") }}</span>
            @endif

            @foreach($sidebarMenus as $sidebarMenuName => $sidebarMenu)
                @php
                    $isActiveMainManu = false;
                    $mainUrl = str_replace('/panel', 'panel', $sidebarMenu['url']);

                    if ($mainUrl == "panel" and request()->path() == "panel") {
                        $isActiveMainManu = true;
                    } else if ($mainUrl != "panel") {
                        $isActiveMainManu = (request()->is($mainUrl) or request()->is($mainUrl.'*'));

                        if (!$isActiveMainManu and !empty($sidebarMenu['extraUrl'])) {
                            $extraUrl = str_replace('/panel', 'panel', $sidebarMenu['extraUrl']);
                            $isActiveMainManu = (request()->is($extraUrl) or request()->is($extraUrl.'*'));
                        }
                    }
                @endphp

                @if(!empty($sidebarMenu['items']))
                    <div class="accordion">
                        <div class="panel-sidebar__menu accordion__title d-flex align-items-center justify-content-between pl-32 pr-20 {{ ($isActiveMainManu) ? 'sidenav-item-active' : '' }}">
                            <div class="d-flex align-items-center flex-1 cursor-pointer" href="#collapseBottom{{ $sidebarMenuName }}" data-parent="#sidebarBottomAccordions" role="button" data-toggle="collapse">
                                <span class="sidebar-icon {{ $isActiveMainManu ? 'text-white' : 'text-gray-500' }}">{!! $sidebarMenu['icon'] !!}</span>
                                <span class="sidebar-text ml-8 font-14 {{ $isActiveMainManu ? 'text-white' : 'text-dark' }}">{{ $sidebarMenu['text'] }}</span>
                            </div>

                            <span class="collapse-arrow-icon d-flex cursor-pointer" href="#collapseBottom{{ $sidebarMenuName }}" data-parent="#sidebarBottomAccordions" role="button" data-toggle="collapse">
                                <x-iconsax-lin-arrow-up-1 class="icons text-gray-400" width="12px"/>
                            </span>
                        </div>

                        <div id="collapseBottom{{ $sidebarMenuName }}" class="collapse accordion__collapse border-top-0 pt-0 mt-0 {{ $isActiveMainManu ? 'show' : '' }}" role="tabpanel">

                            @foreach($sidebarMenu['items'] as $sidebarMenuItem)
                                @php
                                    $itemUrl = str_replace('/panel', 'panel', $sidebarMenuItem['url']);
                                    $isActiveItemManu = (request()->is($itemUrl));
                                @endphp

                                <a href="{{ $sidebarMenuItem['url'] }}" class="d-flex align-items-center panel-sidebar__menu-item text-gray-500 font-14 pl-32 pr-20 {{ ($isActiveItemManu) ? 'sidenav-item-active text-white' : '' }}">
                                    <span class="sidebar-text {{ $isActiveItemManu ? 'text-white' : '' }}">{{ $sidebarMenuItem['text'] }}</span>
                                </a>
                            @endforeach

                        </div>
                    </div>
                @else
                    <a href="{{ $sidebarMenu['url'] }}" class="panel-sidebar__menu d-flex align-items-center justify-content-between pl-32 pr-20 {{ ($isActiveMainManu) ? 'sidenav-item-active' : '' }}">
                        <div class="d-flex align-items-center flex-1 cursor-pointer">
                            <span class="sidebar-icon {{ $isActiveMainManu ? 'text-white' : (!empty($sidebarMenu['className']) ? $sidebarMenu['className'] : 'text-gray-500') }}">{!! $sidebarMenu['icon'] !!}</span>
                            <span class="sidebar-text ml-8 font-14 {{ $isActiveMainManu ? 'text-white' : (!empty($sidebarMenu['className']) ? $sidebarMenu['className'] : 'text-dark') }}">{{ $sidebarMenu['text'] }}</span>
                        </div>

                        @if(isset($sidebarMenu['badge']))
                            <span class="js-support-badge" @if(empty($sidebarMenu['badge'])) hidden @endif style="min-width:20px;height:20px;line-height:20px;padding:0 6px;border-radius:10px;background:#B91C1C;color:#fff;font-size:11px;font-weight:700;text-align:center;">{{ $sidebarMenu['badge'] }}</span>
                        @endif
                    </a>
                @endif
            @endforeach
        </div>
    @endif
@endforeach
