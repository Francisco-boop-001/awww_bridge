# C6. CHIM 3.5.1 client native

**Source outcome.** The owner reported CHIM 3.5.1. Both inspected public 3.5.1 revisions support the history-only bridge's logMessage native.

- The October release promotion e0deb10e7169fbaae95dea3f17af268c23cad608 and the November revision 7f5909b8c58171755dab4d25c3c3c6f83378e796 both register logMessage on AIAgentFunctions in Plugin/Papyrus.cpp at line 5562. The implementation begins at line 2306 and accepts two strings, returns an integer, and sends the event type followed by the two timestamps and the unprefixed payload. The bridge's compile-only native declaration matches.
- When the interaction switch is off, the November client filters known reply triggers and sends other logging traffic with the passive header. awww_scene is absent from the trigger list. This is source evidence for passive forwarding.
- The shipping bridge never routes a reply by name. It forwards the display name and the signed reference ID. Exact-name lookup and the reference check remain required for correct history. Same-display-name and renamed NPCs remain in the Skyrim acceptance.
- The reported version label can correspond to more than one revision. The installed DLL hash, load behavior and delivery of a bridge event have not been verified.

Sources:
- https://github.com/Dwemer-Dynamics/CHIM/commit/e0deb10e7169fbaae95dea3f17af268c23cad608
- https://github.com/Dwemer-Dynamics/CHIM/commit/7f5909b8c58171755dab4d25c3c3c6f83378e796
- https://github.com/Dwemer-Dynamics/CHIM/blob/7f5909b8c58171755dab4d25c3c3c6f83378e796/Plugin/Papyrus.cpp#L2306
- https://github.com/Dwemer-Dynamics/CHIM/blob/7f5909b8c58171755dab4d25c3c3c6f83378e796/Plugin/Papyrus.cpp#L5562
- https://github.com/Dwemer-Dynamics/CHIM/blob/7f5909b8c58171755dab4d25c3c3c6f83378e796/Plugin/ChimInteraction.cpp#L81
- https://github.com/Dwemer-Dynamics/CHIM/blob/7f5909b8c58171755dab4d25c3c3c6f83378e796/Plugin/HTTPManager.cpp#L1200
