Scriptname AwwwChim4EstrusLoader

Function OnChimGameLoaded() Global
    If !CHIM_API.IsPluginEnabled("awww-estrus", "")
        Return
    EndIf
    Quest pluginQuest = Game.GetFormFromFile(0x00000800, "AwwwChim4Estrus.esp") as Quest
    If pluginQuest == None
        Return
    EndIf
    If !pluginQuest.IsRunning()
        pluginQuest.Start()
    EndIf
    AwwwChim4EstrusListener listener = pluginQuest.GetAlias(0) as AwwwChim4EstrusListener
    If listener != None
        listener.Initialize()
    EndIf
EndFunction
