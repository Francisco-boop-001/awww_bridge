# C2. Client effect when the server declines a reply

**Outcome on 2026-11-21. No at the inspected client revision. The owner approved a history-and-memory release.**

- Source inspection, client revision 5ca1bc361d1e11a3c58067599b494b1101c2c77b. requestMessageForEligibleActor dispatches through streamForActor with an eligibility check. An eligible awww_scene request can queue InterruptNPC before the network worker sends the request. An eligibility failure or an active authored scene can prevent the interrupt. See RequestMessageForActor in Papyrus.cpp and streamForActor / QueueInterruptNPC in HTTPManager.cpp.
- Source inspection, same client. InterruptNPC can stop and end current actor dialogue and clears the actor base's voice type until restored. The server cannot undo these client actions by declining the reply. See Misc.cpp, InterruptNPC.
- Source inspection, clone server revision 468584f7bfc34c2eaf76e6188efaf3294f4fd63c. terminate() emits X-CUSTOM-CLOSE, releases request semaphores and exits (lib/auditing.php lines 26–48). The pinned client recognizes the marker. A clean stream close still occurs after the possible interruption.
- Owner decision. The bridge sends a single logMessage. The server never turns an Awww! scene into a directive, including when a request-shaped payload or an old reply setting is present. In-game behavior remains unverified.

Source files:
- https://github.com/Dwemer-Dynamics/CHIM/blob/5ca1bc361d1e11a3c58067599b494b1101c2c77b/Plugin/Papyrus.cpp
- https://github.com/Dwemer-Dynamics/CHIM/blob/5ca1bc361d1e11a3c58067599b494b1101c2c77b/Plugin/HTTPManager.cpp
- https://github.com/Dwemer-Dynamics/CHIM/blob/5ca1bc361d1e11a3c58067599b494b1101c2c77b/Plugin/Misc.cpp
