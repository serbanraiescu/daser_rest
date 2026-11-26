<section class="allergen-information" lang="ro" aria-labelledby="{{ $titleId }}" tabindex="-1">
    <h2 id="{{ $titleId }}">{{ $notice['title'] }}</h2>
    <p>{{ $notice['greeting'] }}</p>
    <p>{{ $notice['introduction'] }}</p>
    <ol>
        @foreach($notice['allergens'] as $allergen)
            <li>{{ $allergen }}</li>
        @endforeach
    </ol>
    <p class="allergen-guidance">{{ $notice['guidance'] }}</p>
    <p>{{ $notice['closing'] }}</p>
</section>
