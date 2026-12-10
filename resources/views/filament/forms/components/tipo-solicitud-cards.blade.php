@php
    $statePath = $getStatePath();
    $defaultValue = \App\Enums\TipoSolicitud::AsignacionPermanente->value;
    $opciones = \App\Enums\TipoSolicitud::cases();
@endphp

<div
    x-data="{
        state: $wire.$entangle('{{ $statePath }}'),
        select(val) {
            this.state = val;
            $wire.set('{{ $statePath }}', val);
        }
    }"
    class="w-full"
>
    <style>
        .choice-grid-solicitud {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            width: 100%;
        }
        @media (max-width: 768px) {
            .choice-grid-solicitud {
                grid-template-columns: 1fr;
            }
        }
        .choice-card-sol {
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            padding: 14px 16px;
            cursor: pointer;
            display: flex;
            gap: 12px;
            align-items: flex-start;
            transition: all .15s ease-in-out;
            background: #ffffff;
            text-align: left;
            user-select: none;
        }
        .choice-card-sol:hover {
            border-color: #93c5fd;
            background: #f8fafc;
        }
        .choice-card-sol.sel {
            border-color: #1b396a;
            background: #eef2f9;
            box-shadow: 0 0 0 1px #1b396a;
        }
        .choice-ico-sol {
            font-size: 24px;
            line-height: 1.2;
            flex-shrink: 0;
        }
        .choice-title-sol {
            font-size: 14.5px;
            font-weight: 700;
            display: block;
            color: #1e293b;
            line-height: 1.3;
        }
        .choice-card-sol.sel .choice-title-sol {
            color: #1b396a;
        }
        .choice-desc-sol {
            font-size: 12.5px;
            color: #64748b;
            display: block;
            margin-top: 3px;
            line-height: 1.4;
        }
    </style>

    <div class="choice-grid-solicitud" role="radiogroup" aria-label="Tipo de solicitud">
        @foreach($opciones as $opc)
            <div
                class="choice-card-sol"
                :class="{ 'sel': (state || '{{ $defaultValue }}') === '{{ $opc->value }}' }"
                @click="select('{{ $opc->value }}')"
                @keydown.enter.prevent="select('{{ $opc->value }}')"
                @keydown.space.prevent="select('{{ $opc->value }}')"
                role="radio"
                :aria-checked="((state || '{{ $defaultValue }}') === '{{ $opc->value }}') ? 'true' : 'false'"
                tabindex="0"
            >
                <div class="choice-ico-sol">{{ $opc->icono() }}</div>
                <div>
                    <span class="choice-title-sol">{{ $opc->label() }}</span>
                    <span class="choice-desc-sol">{{ $opc->descripcion() }}</span>
                </div>
            </div>
        @endforeach
    </div>
</div>
