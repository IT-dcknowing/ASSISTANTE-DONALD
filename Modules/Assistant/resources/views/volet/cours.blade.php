@foreach($panneaux as $panneau)
    @include($panneau['vue'], $panneau['donnees'])
@endforeach
