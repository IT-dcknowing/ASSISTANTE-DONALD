@switch($etat)
    @case('relie') <span class="badge b-ok">Relié</span> @break
    @case('lecture') <span class="badge b-or">Relié, en lecture seule</span> @break
    @case('a_controler') <span class="badge b-contour">À vérifier</span> @break
    @default <span class="badge b-contour">{{ \Modules\Core\Support\Configuration::PAS_TERMINEE }}</span>
@endswitch
