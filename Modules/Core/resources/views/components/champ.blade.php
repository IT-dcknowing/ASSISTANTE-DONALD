@props(['nom', 'libelle', 'type' => 'text', 'valeur' => null, 'aide' => null, 'options' => null, 'requis' => false, 'revelerUrl' => null, 'revelerCle' => null])
@php($erreur = $errors->first($nom))
<label class="champ">
    <span class="etiquette">{{ $libelle }}@if($requis) <span class="text-or-brun" aria-hidden="true">*</span>@endif</span>
    @if($options !== null)
        <select name="{{ $nom }}" {{ $attributes->merge(['class' => 'saisie'.($erreur ? ' erreur' : '')]) }} @required($requis)>
            @foreach($options as $cle => $texte)
                <option value="{{ $cle }}" @selected((string) old($nom, $valeur) === (string) $cle)>{{ $texte }}</option>
            @endforeach
        </select>
    @elseif($type === 'textarea')
        <textarea name="{{ $nom }}" {{ $attributes->merge(['class' => 'saisie'.($erreur ? ' erreur' : '')]) }} @required($requis)>{{ old($nom, $valeur) }}</textarea>
    @elseif($type === 'password')
        {{-- Mot de passe : un œil pour afficher / masquer la saisie (Alpine, sans script en ligne). --}}
        <span class="relative block" x-data="{
            visible: false,
            chargement: false,
            async basculer() {
                if (! this.visible && ! $refs.champ.value && @js($revelerUrl) && @js($revelerCle)) {
                    this.chargement = true;
                    try {
                        const r = await fetch(@js($revelerUrl), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                            },
                            body: JSON.stringify({ cle: @js($revelerCle) })
                        });
                        if (r.ok) {
                            const data = await r.json();
                            if (data.valeur) {
                                $refs.champ.value = data.valeur;
                            }
                        }
                    } finally {
                        this.chargement = false;
                    }
                }
                this.visible = ! this.visible;
            }
        }">
            <input x-ref="champ" type="password" :type="visible ? 'text' : 'password'" name="{{ $nom }}" value="" {{ $attributes->merge(['class' => 'saisie w-full !pr-12'.($erreur ? ' erreur' : '')]) }} @required($requis)>
            <button type="button" class="absolute right-1.5 top-1/2 -translate-y-1/2 grid place-items-center w-9 h-9 rounded-lg text-gris hover:text-black hover:bg-black/5"
                @click="basculer()" :disabled="chargement" :aria-label="visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe'" aria-label="Afficher le mot de passe">
                <span x-show="! visible"><x-core::icone nom="oeil" taille="18" /></span>
                <span x-show="visible" x-cloak><x-core::icone nom="oeil-barre" taille="18" /></span>
            </button>
        </span>
    @else
        <input type="{{ $type }}" name="{{ $nom }}" value="{{ old($nom, $valeur) }}" {{ $attributes->merge(['class' => 'saisie'.($erreur ? ' erreur' : '')]) }} @required($requis)>
    @endif
    @if($erreur)<span class="aide erreur">{{ $erreur }}</span>@elseif($aide)<span class="aide">{{ $aide }}</span>@endif
</label>
