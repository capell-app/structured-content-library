@php
    /** @var list<\Capell\StructuredContentLibrary\Data\PublicStructuredContentItemData> $items */
    $card = 'rounded-xl border border-[var(--foundation-border)] bg-[var(--foundation-card-bg)] p-6';
@endphp

<x-dynamic-component
    :component="$wrapper"
    class="capell-structured-content"
    :$container
    :$containerKey
    :index="$loop->index"
    :$widget
>
    <div class="py-8">
        @if ($title !== '' || filled($content))
            <x-capell::content
                class="mb-8"
                heading-tag="h2"
                heading-size="h2"
                :$title
                :$content
            />
        @endif

        @if ($layout === 'questions')
            <div class="space-y-3">
                @foreach ($items as $item)
                    <details class="{{ $card }}">
                        <summary
                            class="cursor-pointer font-semibold text-[var(--foundation-heading-fg)]"
                        >
                            {{ $item->payload['question'] ?? $item->title }}
                        </summary>
                        <div class="mt-3 space-y-3">
                            @if (isset($item->payload['answer']))
                                <p class="whitespace-pre-line">{{ $item->payload['answer'] }}</p>
                            @endif

                            {!! $item->summary !!} {!! $item->content !!}
                        </div>
                    </details>
                @endforeach
            </div>
        @elseif ($layout === 'logos')
            <ul
                class="flex flex-wrap items-center gap-6"
                role="list"
            >
                @foreach ($items as $item)
                    @php
                        $name = $item->payload['company'] ?? $item->title;
                        $url = $item->payload['url'] ?? null;
                    @endphp

                    <li>
                        <{{ $url === null ? 'span' : 'a' }}
                            @if ($url !== null) href="{{ $url }}" @endif
                            class="inline-flex items-center"
                        >
                            @if ($item->logo !== null)
                                {{-- The logo is all there is to read, so it says the name when it has no words of its own. --}}
                                <img
                                    class="h-12 w-auto object-contain"
                                    src="{{ $item->logo->url }}"
                                    alt="{{ filled($item->logo->alt) ? $item->logo->alt : $name }}"
                                    @if ($item->logo->width && $item->logo->height) width="{{ $item->logo->width }}" height="{{ $item->logo->height }}" @endif
                                    loading="lazy"
                                    decoding="async"
                                />
                            @else
                                <span class="font-semibold">{{ $name }}</span>
                            @endif
                        </{{ $url === null ? 'span' : 'a' }}>
                    </li>
                @endforeach
            </ul>
        @else
            <ul
                class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3"
                role="list"
            >
                @foreach ($items as $item)
                    @php
                        $payload = $item->payload;
                        $quoted = $layout === 'quotes' && isset($payload['quote']);
                        $name = $quoted ? $payload['attribution'] ?? $item->title : $item->title;
                        $kicker = $payload['eyebrow'] ?? ($payload['resource_kind'] ?? null);
                        $lines = array_filter([$payload['subtitle'] ?? null, implode(', ', array_filter([$payload['role'] ?? null, $payload['company'] ?? null]))]);
                        $address = array_filter([$payload['street_address'] ?? null, trim(($payload['postal_code'] ?? '') . ' ' . ($payload['locality'] ?? '')), $payload['region'] ?? null, $payload['country_code'] ?? null]);
                    @endphp

                    <li class="{{ $card }}">
                        @if ($item->image !== null)
                            <x-capell-block-library::picture-link
                                :url="$quoted ? null : ($payload['url'] ?? null)"
                            >
                                <img
                                    class="mb-4 h-auto w-full rounded-lg object-cover"
                                    src="{{ $item->image->url }}"
                                    alt="{{ $item->image->alt }}"
                                    @if ($item->image->width && $item->image->height) width="{{ $item->image->width }}" height="{{ $item->image->height }}" @endif
                                    loading="lazy"
                                    decoding="async"
                                />
                            </x-capell-block-library::picture-link>
                        @endif

                        @if ($quoted)
                            <blockquote class="mb-4 whitespace-pre-line">
                                {{ $payload['quote'] }}
                            </blockquote>
                        @endif

                        @if ($kicker !== null)
                            <p class="mb-1 text-sm font-semibold">{{ $kicker }}</p>
                        @endif

                        @if ($quoted)
                            <p class="font-semibold text-[var(--foundation-heading-fg)]">{{ $name }}</p>
                        @else
                            <{{ $itemHeading }}
                                class="text-lg font-semibold text-[var(--foundation-heading-fg)]"
                            >
                                @if (isset($payload['url']))
                                    <a
                                        href="{{ $payload['url'] }}"
                                        >{{ $name }}</a
                                    >
                                @else
                                    {{ $name }}
                                @endif
                            </{{ $itemHeading }}>
                        @endif

                        @foreach ($lines as $line)
                            <p class="text-sm">{{ $line }}</p>
                        @endforeach

                        @if (filled($item->summary) || filled($item->content))
                            <div class="mt-3 space-y-3">
                                {!! $item->summary !!} {!! $item->content !!}
                            </div>
                        @endif

                        @if ($address !== [])
                            <address class="mt-3 not-italic">
                                @foreach ($address as $line)
                                    <span class="block">{{ $line }}</span>
                                @endforeach
                            </address>
                        @endif

                        @if (isset($payload['phone']) || isset($payload['email']))
                            <p class="mt-3 text-sm">
                                @isset($payload['phone'])
                                    <a
                                        class="block"
                                        href="tel:{{ preg_replace('/[^0-9+]/', '', $payload['phone']) }}"
                                        >{{ $payload['phone'] }}</a
                                    >
                                @endisset

                                @isset($payload['email'])
                                    <a
                                        class="block"
                                        href="mailto:{{ $payload['email'] }}"
                                        >{{ $payload['email'] }}</a
                                    >
                                @endisset
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-dynamic-component>
