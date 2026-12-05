<?php
declare(strict_types=1);

final class NpcMaster
{
    public static ?string $refid = '00013483';
    public static ?string $memoryRefid = '00013483';

    public function getByName(string $name): array
    {
        return ['id' => 1, 'npc_name' => 'Sigrid', 'refid' => self::$refid];
    }

    public function getPluginData(int $npcId, string $namespace): array
    {
        $identity = self::$memoryRefid === null ? ['v' => 1] : ['v' => 2, 'refid' => self::$memoryRefid];
        return $identity + [
            'scenes' => 1, 'last_end' => 'left', 'last_mood' => 'bashful',
            'last_gamets' => 600, 'last_real' => time() - 601, 'last_reply_real' => 0,
        ];
    }
}

function chimRegisterPromptInjection(string $slot, string $key, Closure $render): void
{
    if ($key === 'awww_bridge_memory') {
        $GLOBALS['awwwTestPrompt'] = $render;
    }
}

require __DIR__ . '/../server/context_pre.php';

$GLOBALS['HERIKA_NAME'] = 'Sigrid';
$GLOBALS['PLAYER_NAME'] = 'Dova';
$context = ['herika_name' => 'Sigrid', 'game_request' => ['inputtext', '90123', '601']];
$render = $GLOBALS['awwwTestPrompt'];
$expected = 'Dova has fussed over you playfully (head pats and the like) once; last time you seemed bashful';

check($render('character_bottom', $context) === $expected, 'stable-reference NPC keeps access to Awww memory');
NpcMaster::$refid = '00023483';
check($render('character_bottom', $context) === '', 'same profile with a different full stable reference gets no old memory');
NpcMaster::$refid = '0x00013483';
check($render('character_bottom', $context) === $expected, 'restoring the bound reference restores its prompt memory');
NpcMaster::$memoryRefid = null;
check($render('character_bottom', $context) === '', 'legacy memory without an actor reference stays out of prompts');
NpcMaster::$memoryRefid = 'FE004905';
NpcMaster::$refid = '0xfe004905';
check($render('character_bottom', $context) === $expected, 'light-plugin reference keeps access to Awww memory');
foreach (['FF001749', '0xff001749', null, '001749', '00000000'] as $refid) {
    NpcMaster::$refid = $refid;
    check($render('character_bottom', $context) === '',
        'prompt blocks old Awww memory when the stored reference is ' . var_export($refid, true));
}

unset($GLOBALS['awwwTestPrompt'], $GLOBALS['HERIKA_NAME'], $GLOBALS['PLAYER_NAME']);
