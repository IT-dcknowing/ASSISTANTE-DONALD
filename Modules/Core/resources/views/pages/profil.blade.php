<x-core::layouts.app titre="Profil">
    <x-core::titre surtitre="Identité" titre="Profils" sous="Gérez votre profil personnel et celui de votre assistante Donalde, section par section, avec vos photos." />

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        {{-- Section 1 : Profil de l'utilisateur (KEYMAN Constant) --}}
        <form method="POST" action="{{ route('core.profil.utilisateur') }}" enctype="multipart/form-data" class="carte p-6 flex flex-col gap-5">
            @csrf @method('PUT')
            <div class="flex items-center gap-4">
                @if($utilisateur->avatar_chemin)
                    <img src="{{ route('core.profil.photo', 'utilisateur') }}?v={{ $utilisateur->updated_at?->timestamp }}" alt="Photo de {{ $utilisateur->name }}" class="w-16 h-16 rounded-full object-cover border-2 border-black flex-none">
                @else
                    <span class="w-16 h-16 rounded-full bg-or border-2 border-black grid place-items-center font-display font-extrabold text-xl flex-none">
                        {{ str($utilisateur->name)->substr(0, 1)->upper() }}
                    </span>
                @endif
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg m-0 [overflow-wrap:anywhere]">{{ $utilisateur->name }}</h2>
                    <p class="aide m-0">{{ $utilisateur->libelleRole() }}</p>
                </div>
                <a href="{{ route('core.securite') }}" class="btn btn-blanc btn-sm"><x-core::icone nom="cadenas" taille="14" /> Sécurité</a>
            </div>

            <x-core::champ nom="name" libelle="Nom complet" :valeur="$utilisateur->name" requis />
            <x-core::champ nom="email" libelle="Adresse e-mail" type="email" :valeur="$utilisateur->email" requis />

            <div>
                <label class="micro block mb-1.5" for="photo-utilisateur">Photo de profil (JPG, PNG, WebP · 2 Mo max)</label>
                <input id="photo-utilisateur" type="file" name="photo" accept="image/*" class="saisie text-xs">
                @error('photo')<p class="text-xs text-alerte mt-1">{{ $message }}</p>@enderror
                @if($utilisateur->avatar_chemin)
                    <label class="flex items-center gap-2 text-xs mt-2">
                        <input type="checkbox" name="retirer_photo" value="1" class="accent-black"> Retirer ma photo actuelle
                    </label>
                @endif
            </div>

            <button class="btn btn-or w-full">Enregistrer mon profil</button>
        </form>

        {{-- Section 2 : Profil de Donalde --}}
        <form method="POST" action="{{ route('core.profil.donald') }}" enctype="multipart/form-data" class="carte p-6 flex flex-col gap-5">
            @csrf @method('PUT')
            <div class="flex items-center gap-4">
                @if($donald['avatar'])
                    <img src="{{ route('core.profil.photo', 'donald') }}?v={{ md5((string) $donald['avatar']) }}" alt="Photo de {{ $donald['nom'] }}" class="w-16 h-16 rounded-full object-cover border-2 border-or flex-none">
                @else
                    <span class="w-16 h-16 rounded-full bg-black text-or border-2 border-or grid place-items-center flex-none">
                        <x-core::icone nom="donalde" taille="26" />
                    </span>
                @endif
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg m-0 truncate">{{ $donald['nom'] }}</h2>
                    <p class="aide m-0">{{ $donald['fonction'] }}</p>
                </div>
            </div>

            <x-core::champ nom="nom" libelle="Nom de l’assistante" :valeur="$donald['nom']" requis />
            <x-core::champ nom="fonction" libelle="Fonction affichée" :valeur="$donald['fonction']" requis />
            <x-core::champ nom="bio" libelle="Présentation courte" type="textarea" rows="3" :valeur="$donald['bio']" />

            <div>
                <label class="micro block mb-1.5" for="photo-donald">Photo de Donalde (JPG, PNG, WebP · 2 Mo max)</label>
                <input id="photo-donald" type="file" name="photo" accept="image/*" class="saisie text-xs">
                @error('photo')<p class="text-xs text-alerte mt-1">{{ $message }}</p>@enderror
                @if($donald['avatar'])
                    <label class="flex items-center gap-2 text-xs mt-2">
                        <input type="checkbox" name="retirer_photo" value="1" class="accent-black"> Retirer la photo actuelle de Donalde
                    </label>
                @endif
            </div>

            <button class="btn btn-noir w-full">Enregistrer le profil de Donalde</button>
        </form>
    </div>
</x-core::layouts.app>
