<?php
declare(strict_types=1);

namespace Awww\Estrus;

use Chim\Managers\PluginManager\Api\{Hooks, PluginInterface, PluginRegistrar, TurnKind};

final class Plugin implements PluginInterface
{
    public function register(PluginRegistrar $registrar): void
    {
        $context = $registrar->context();
        $store = new Storage($context);
        $bridge = new Gateway($context, $store, ProofPush::send(...));
        $registrar->route('POST', 'pulse', $bridge->pulse(...));
        $registrar->route('POST', 'outcome', $bridge->outcome(...));
        $registrar->route('POST', 'proof', $bridge->proof(...));
        $registrar->route('GET', 'status', $bridge->status(...));
        $registrar->route('GET', 'pacing', $bridge->pacing(...));
        $registrar->route('POST', 'field', $bridge->field->route(...));
        $registrar->route('POST', 'control', $bridge->control(...));
        $registrar->route('POST', 'forget', $bridge->field->forget(...));
        $bridge->field->promises->register($registrar);
        (new Rehearsal($context, $store))->register($registrar);
        $registrar->filter(Hooks::DIALOGUE_RESPONSE_SCHEMA, $bridge->field->schema(...));
        $registrar->filter(Hooks::DIALOGUE_REPLY_CHECKED, $bridge->field->checked(...));
        $registrar->on(Hooks::PLUGIN_TURN_COMPLETED, $bridge->handoff(...));
        $registrar->filter(Hooks::PLUGIN_TURN_REQUESTED, $bridge->turn(...));
        $registrar->filter(Hooks::DIALOGUE_REQUEST_RECEIVED, $bridge->request(...), 900);
        $registrar->filter(Hooks::DIALOGUE_CONTEXT_SECTIONS, $bridge->sections(...), 100, [TurnKind::PLAYER]);
        $registrar->filter(Hooks::DIALOGUE_UNPROMPTED_DECIDE, $bridge->floor(...));
        $registrar->on(Hooks::PLUGIN_SETTINGS_CHANGED, $bridge->settingsChanged(...));
        $registrar->on(Hooks::DIALOGUE_REPLY_COMPLETED, $bridge->generated(...));
        $registrar->service('department', new Department($store));
    }
}
