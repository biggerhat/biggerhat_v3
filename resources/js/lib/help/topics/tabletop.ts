/**
 * Help for the Tabletop (the sandbox at /tools/tabletop and a game's board). About how it works, in the words on its screens.
 * Terrain trait wording follows the Comprehensive Rules Guide (p.56-57) because the editor shows it as a tooltip.
 * When a tabletop feature is added or changes, change its entry here (docs/features/help.md).
 */
import { SURFACES_PER_PIECE, SURFACE_MAX_TOP, type TerrainTrait } from '../../tabletop/geometry.ts';
import { TERRAIN_PRESETS } from '../../tabletop/terrainPresets.ts';
import type { HelpTopic } from '../types.ts';

/** What each terrain trait means, for the trait checkboxes' tooltips and the terrain help. */
export const TRAIT_HELP: Record<TerrainTrait, string> = {
    blocking: 'Cannot be seen through, so it can block sight lines. Models within 2" of it get cover if a sight line crosses it.',
    climbable: 'Models cannot move through it but can move across its top and climb its sides with a Walk.',
    impassable: 'Models and markers cannot move through it, and nothing can be made or placed overlapping it.',
    concealing: 'A model whose sight line passes through it has concealment. Most fog banks are concealing.',
    dense: 'Sight can be drawn into or out of it but not through it. Most woods are dense.',
    hazardous: 'A model that moves through it, touches it or acts in it suffers its effect, at most once per activation.',
    destructible: 'Can be targeted with the Slam action to remove it from play.',
    severe: 'Moving through it costs twice as much movement.',
    ramp: 'Stairs or a ramp: a model goes up or down it without climbing or falling, so the height change costs no movement.',
};

const tabletop: HelpTopic = {
    slug: 'tabletop',
    title: 'Tabletop',
    summary: 'A 36 by 36 inch table for placing models and terrain, measuring, checking sight lines and keeping a game on the board.',
    route: 'tools.tabletop',
    sections: [
        {
            id: 'start',
            title: 'Getting started',
            intro: 'The tabletop keeps track of bases, terrain and distances so you do not have to. It is a sandbox on its own, and the board of a game.',
            items: [
                {
                    title: 'The tabs',
                    body: "Four tabs sit at the top of the side column (three when watching a game). Models is for the models and markers on the table: moving, measuring and their health. In a game each crew's crew card is listed first, above its models: its name opens the card. Terrain is for laying out the table. Game is the turn, points and soulstones beside the table: in a game it shows the tracker's turn, each player's points and soulstones, the strategy, the scheme you hold and the scheme pool (change the soulstones on the play screen, and keep both open side by side if you like: a change made in one shows in the other within a second). In a game the Game tab also has End my turn: score and choose a scheme, a window where you give your strategy VP, say whether the scheme was scored (1 or 2 VP, up to 6 over the game), stood on or abandoned, and choose your next scheme from the pool (if that scheme asks you to name a model, a marker or a bit of terrain, the fields are right there; the once-a-game strategy bonus can be marked as the only point); it is the same as Submit Turn on the play screen, and any end-of-turn tokens that are taken off are listed with an Undo. Each side's card also shows the scheme the other player last revealed (scored or abandoned; one they only stood on stays hidden), and the next turn begins when both players have done it. In a solo game the second side is scored here too: you say which scheme it was playing when it scores or discards one, or keep it hidden. Above the table, a strip of four steps (Start phase, Initiative, Activations, End of turn) shows where the turn is and what to do next; when every model has activated, the End my turn button comes up in the strip. Right after deployment, Choose your scheme opens the same way, and the game starts when both players have chosen. Fix a mistake corrects the score of the turn that just finished, or a scheme picked wrongly. Finish the game asks the other player to agree (a solo game ends at once, after you say which scheme the opponent was playing), Abandon game ends it for both, and when it is over the tab shows who won with a link to the game summary. A game made for the tabletop app opens on this board once it reaches the table; The play screen, in the page header, is still there for anything only it has; in the sandbox it is turn, VP and Soulstone counters kept on this device, with a Reset. Table is for the table itself: saving and loading it, its surface, deployment zones and what is drawn on it. Switch with a click, or with the left and right arrow keys while a tab has focus. The question mark beside the tabs opens this help.",
                },
                {
                    title: 'Looking around',
                    body: 'Zoom with the buttons in the bar above the board, the mouse wheel or a pinch, and drag empty table to move around. Zoom is only a view: nothing on the table changes.',
                },
                {
                    title: 'The sandbox',
                    body: 'Open Tabletop from the Play menu. Add a character to put its model on the table at its real base size, with its Sz, Sp and health. Signed in, the same window has "From a saved crew": press Add crew beside one of your Crew Builder crews to put its master, totem and hires on the table in rows at the top left of the view, on the side chosen above, ready to drag into place (its crew upgrade goes only on the models its cards are for; custom models have no card, so they are left off, and the window says how many). The sandbox keeps your table on this device. Use Save table (on the Table tab) to keep one in My tables and share it by link; Load table (or the Random table button beside it) opens a window with a Random table rolled for you at the top: it is built to the table guide (about half covered, lanes at least 50mm wide, nothing walled off, the same on both sides). Press Roll again for another, or type a Table number to get the same table someone else rolled, then Use this table. The board keeps your deployment in mind when it checks the lanes.',
                },
                {
                    title: 'The board of a game',
                    body: 'Open it from a game, or from Tabletop in the Play menu. The crew from the game is on the table. Drag your own models; the other crew is locked and only its player can move it. Either player can lay out the terrain. Everything is saved with the game, and anyone watching an observable game sees it update, read only.',
                },
                {
                    title: 'The model list',
                    body: "In a game each side's list has a heading with its colour and player (Red Player: Meddlesome, say): press it to fold that side's list away; choosing one of its models on the table opens it again. On a wide screen the side column scrolls on its own, so the table stays put, and choosing a model on the table brings its row into view. Each model has the same row as the game tracker: health, activation, tokens and its card (tap the name). Choose a row, or tap the model, and the Options button opens what is specific to the table, in groups: Check (sight guidelines, your scheme's model), Movement (what it ignores, with an All button for every kind at once and Vertical distance for models like Expert Climber, whose climbs and drops cost no movement; and going under or on top of terrain; a character with Unimpeded or Incorporeal is added with the terrain its card says it ignores already ticked), Fate (a flip for the model, on one row: minus, plus, Flip), and Notes and auras, with Mark killed and Remove together at the end. Under the model's name, small chips say what the ground does to it: Concealment, Hazardous, Severe or Dense when its base is on that terrain, Cover (terrain) when blocking terrain is within 2 inches, and High ground when it stands 2 inches or more up. Each kind has its own colour: purple for Concealment, green for Cover, red for Hazardous, amber for Severe, grey for Dense and blue for High ground. Hover a chip for the reason. The chips look at the ground only: an aura that conceals the model (a Concealing aura, say) is not counted, so apply it yourself when it comes up. Whether a particular shot gets cover or concealment depends on who is shooting, which the sight guidelines show. Add characters, markers and terrain with the Add button above the list; in a game the same menu has Summon, which adds a model your crew can summon (the ones your crew lists come first) and leaves it beside the table to be set down. Generic model adds a figure with no card (for campaign and co-op games) by base size, 30, 40 or 50mm; its options let you rename it and change its health, and it is picked up with Remove model. A new marker appears in your side's corner of the table (side A top left, side B bottom right) with a yellow dotted outline until you pick it up and move it, so you can tell it from the markers already out. Bring to front and Send to back, in a model's options, change which piece is drawn on top on your screen (smaller bases are drawn above larger ones, so a big model does not hide the markers it stands on). With a large crew, turn on Compact model list (Table tab, under Surface and zones) for one line per model: its name, health, Options and a menu with Tokens, Upgrades and Replace. The choice is kept on this device. Open options with the card (same place) makes a model's card and its options open and close together. Right-click a model (or a picked group) for a quick menu: health, tokens added to every model at once, Activated, Mark killed, and the layer buttons; right-click a marker for its Counter and Pick up, and right-click empty table to add a marker right where you clicked. Drag with the right button still moves the view. In a game with another player, Ping here in that menu (or Alt + click on the table) shows them a pulsing ring where you point, for a few seconds. They also see a dashed line and the distance while you drag a model or use the ruler; turn that off with Show my measuring in the Table tab.",
                    image: {
                        src: 'tabletop/model-options.webp',
                        alt: "A model's options panel: its size and position, a Sight guidelines button, a Mark killed button, the Ignores terrain, Fate flip and Notes sections, and Add aura.",
                        callouts: ['Sight guidelines.', 'What the model ignores.', 'Mark killed.'],
                    },
                },
            ],
        },
        {
            id: 'moving',
            title: 'Moving models',
            intro: 'Drag a model to move it. A line follows it, and the note under the table says how far it went and what it crossed.',
            items: [
                {
                    title: 'Walk, Charge, Jump, Flight, Place',
                    body: 'Choose how the model moves with the buttons in the bar above the board (next to Ruler and Step). Walk spends movement and is stopped by terrain. Charge is a straight line up to its Sp (a model that ignores impassable terrain, ticked under Ignores terrain, is not stopped by climbable terrain), once per activation and not while engaged. It is not a Walk, so it cannot climb: the sides of climbable terrain are impassable, and the note says so when a Charge touches a piece taller than the model stands on. Jump crosses a gap. Flight is a Walk that ignores terrain height. Place puts a model down within a range with no movement. Hover a button for its short description. For Place, its range and Whole base are in the note that opens under the tabs. Pressing Ruler or Step does not rearrange the toolbar: choosing a move button simply goes back to moving models.',
                },
                {
                    title: 'Step',
                    body: 'Turn on Step, then grab the same model again to carry on from where you dropped it: 2" one way and 5" another is 7". Without Step, a new drag starts a fresh measure. In Step, a Walk or Flight can go no further than its Sp: the green ring is what is left, measured out from the edge of the base, and it shrinks and moves to the new spot after every step. Undo step takes back the last leg, Cancel move (or Escape) puts the model back where it began, and Confirm move keeps it where it is, finishes the move and gives it a fresh measure.',
                },
                {
                    title: 'Picking several models',
                    body: 'With a mouse, drag across empty table in the Models tab to draw a box: every model and marker inside it is picked and ringed. Hold Shift while you drag to pick only the models you may move. The bar then shows how many are picked, with Activated, Not activated and Let go; Escape or a click on bare table lets them go too. Drag one of the picked models to move them all together (each keeps its place around the one you hold; this is not measured as a Walk or a Charge, and one Undo puts the whole group back). Move the view with the right button + drag, Space + drag, the middle button, or (on a touch screen) a plain drag.',
                },
                {
                    title: 'Undo',
                    body: 'The Undo button at the start of the bar above the board (or Ctrl+Z, Cmd+Z on a Mac) puts the last moved model back where it was (or the whole group, if you moved a group together), one move at a time, up to the last 50 this visit. If the last thing you did was mark a model killed from the table, Undo brings that model back instead. In the Terrain tab, Ctrl+Z takes back the last terrain change instead. A Walk that clips the corner of a taller piece on the way counts the climb, because the model goes up and over it.',
                },
                {
                    title: 'What the note tells you',
                    body: 'The note reports the distance against the Sp, heights climbed, severe or hazardous terrain crossed, and whether the model is engaged. A model that ends overlapping another base or impassable terrain gets a red outline, and you can move it to the nearest legal spot.',
                },
                {
                    title: 'What its card lets it ignore',
                    body: 'A model\'s options have a "From its card" part when its abilities, actions or triggers say so. The upgrades attached to the model count too, and so does the crew upgrade, but only on the models its cards are for ("Friendly unique EVS models gain..."); a card that names no one is the master\'s. In a game the board checks again when an upgrade is attached or removed. Terrain a model always ignores (Unimpeded) is ticked under Ignores terrain when it is added, in the sandbox and on a game\'s board. A card that lets one move or one action ignore terrain (Clamber, Breakneck Pace) is listed with a tick box: tick it before you move that model and the note counts the move as ignoring that terrain, and untick it afterwards. A card that changes its Sp (+2 Sp on a Charge) is listed the same way: tick it and the move\'s Sp, the green reach ring and the note use the new number (an engaged model\'s Walk is still half of it); one that is always on (+1 Sp) is applied without a tick and shown as "always". A card that lets a move pass other models (Flight) is listed as a reminder; the tabletop does not measure that. Ignoring vertical distance (Expert Climber) is the Vertical distance box under Ignores terrain, which makes a climb or a drop cost nothing. These choices are not kept when the page reloads.',
                },
                {
                    title: 'Models that are not on the table yet',
                    body: 'A summoned model shows "Place on the table" in its row. Say which of your models summoned it and how far it may go ("Summoned by" and "within" inches): a dashed line shows where it may go, a tap farther away is pulled in to it, and a spot that is not legal is refused with the reason. Leave it on "anywhere" if the effect has no limit. Then tap the table. A replaced model asks to be set down touching where the original stood (see On the board of a game).',
                },
                {
                    title: 'Locked models',
                    body: "In a game you can only move your own crew. The other player's models are drawn where they are and cannot be dragged. When an action or trigger moves one of them, choose it and press Ask (their name) to move it, then tap the table where it should go. They see a dashed ghost there and an ask in the Models tab: Move it puts the model there, No leaves it, and you can Withdraw your ask. There is one ask per model at a time.",
                },
            ],
        },
        {
            id: 'measuring',
            title: 'Measuring and sight',
            intro: 'Everything is measured edge to edge on the bases.',
            items: [
                {
                    title: 'Ruler',
                    body: 'Choose Ruler, then press on a model (or a spot on the table) and drag to another. The readout gives the horizontal distance edge to edge and the difference in height.',
                },
                {
                    title: 'Sight guidelines',
                    body: "The guide panel starts with Range: the distance from the edge of the model to the point you aim at, or to the edge of the model or marker the lines point at. If the lines are aimed at something off the part of the table you can see, an arrow at the edge of the view points toward it and the panel has a Show it button. In a model's Options, turn on Sight guidelines. Lines leave each side of its base in the direction you drag; the board says whether line of sight is clear or blocked, whether the target has cover or concealment, and why. While they are on, the Sight guidelines note under the tabs has an Aim button for aiming them again. They stay on until you turn them off: press G, press Escape (with no model chosen), or use the button again. To move the view while they are on, hold Space and drag, or drag with the middle or right mouse button.",
                },
                {
                    title: 'Auras and markers',
                    body: 'Markers and generic models you have placed are listed under their crew in the Models tab, and strategy markers under their own heading; tap a row to choose it, and its options open right under it. Dragging a marker shows how far it is from the last model you chose. A killed model is not counted as inside an aura. A model can carry an aura of concealing, dense, hazardous or severe terrain; the area is drawn on the table and counts for sight and movement. When a card says it creates such an area (Storm of Steel), its options list it under "From its card" with an Add aura button that fills in the range and the terrain; the card\'s note that friendly models are unaffected is shown but not applied, so take those models out by hand. Markers are added from the marker list, which opens with Strategy markers, Scheme markers and Remains at the top (type to search the rest). You can have five of each kind, except Strategy markers and Scheme markers, which have no limit. A Strategy marker starts neutral and either player can move it: select it and, under Aligned to, choose Neutral or the colour of a side to turn it over (Turf War), and use the minus and plus beside each player to count on it (Voting); the counts show beside the marker. Either player can share an aura on any marker, a strategy marker included. The options of a marker have a Counter (for votes, progress and the like) that either player can change; the number shows on the marker. A marker lists the models near it.',
                },
                {
                    title: 'Table lines and zones',
                    body: 'Show table lines draws the centre axes and the middle of each 18 inch quarter. The table lines, the edges of the deployment zones and the centre line are drawn above the terrain and the models, so nothing hides them. Snap markers to table lines (beside it) puts a marker you drop within 2 inches of the middle of the table or of a quarter exactly on it, so setup is not done by eye. Levels you have hidden with Level shown stay on the table as a faint fill with a dashed outline. Choosing a deployment draws its zones. Show full names puts the name of each model in small type under its base (the letters on a base are the initial of each word of its name, leaving out "the", "and" and "of": Grave Goo is GG, a one-word name gives two letters, and two bases that would read the same are numbered, GG1 and GG2). Show terrain heights turns the "Ht 3" labels on the terrain on or off (these switches, and the surface and deployment, are on the Table tab under Surface and zones).',
                },
            ],
        },
        {
            id: 'terrain',
            title: 'Building terrain',
            intro: 'Pieces are made of levels. Each level has an outline and a height, which is what movement, sight and cover use.',
            items: [
                {
                    title: 'Start from a preset',
                    body: `Pick a piece in the list and press Add. The presets are: ${TERRAIN_PRESETS.map((p) => p.label).join('; ')}.`,
                    image: {
                        src: 'tabletop/terrain-editor.webp',
                        alt: 'The Terrain tab: the table summary, a list of preset pieces with an Add button, Draw an outline, and for a chosen piece its name, turn buttons, background, building, rules card and traits.',
                        callouts: [
                            'The list of presets, and Add.',
                            'Draw an outline: make your own shape.',
                            'Turn the chosen piece 90 degrees or 15 degrees either way.',
                            'Traits: how the piece behaves.',
                        ],
                    },
                },
                {
                    title: 'Draw your own outline',
                    body: 'Press Draw outline, then tap the board to put down corners (they snap to half inches). Tap the first corner again, or press Finish, to close the shape. Undo corner takes the last one back and Cancel drops the shape.',
                },
                {
                    title: 'Move, turn and reshape',
                    body: 'Drag a piece to move it. Select it, then drag a corner dot to reshape it, or drag the dot in the middle of an edge to add a corner. Turn 90 degrees, or 15 degrees either way, rotates every level together. Duplicate copies a piece, Delete removes it, and Undo takes back your last change. On a phone the terrain editor opens as a sheet over the lower part of the screen, with the whole board still in view above it, so you see each change as you make it; press Done to close it.',
                },
                {
                    title: 'Levels and heights',
                    body: `A piece can have up to ${SURFACES_PER_PIECE} levels, each with its own outline and height from 0 to ${SURFACE_MAX_TOP} inches. A tower is a low level with a smaller, higher one on top. Add a level in the piece's Levels list; a level's handles show when you open it. A model stands at the height of the highest level that holds at least half its base.`,
                },
                {
                    title: 'Traits',
                    body: `Traits say how a piece behaves; hover one in the editor for its description. ${Object.entries(TRAIT_HELP)
                        .map(([t, text]) => `${t === 'ramp' ? 'Stairs / ramp' : t[0].toUpperCase() + t.slice(1)}: ${text}`)
                        .join(' ')}`,
                },
                {
                    title: 'Stairs and ramps',
                    body: 'The Stairs and Ramp presets, or the "stairs / ramp" trait on any piece, let a model change height without paying to climb or suffering a fall. A move straight up the side of a platform still counts the climb.',
                },
                {
                    title: 'Bridges and archways',
                    body: 'Turn on "Archway beneath" for a level to make a bridge: models that fit under it can stand and walk beneath, and sight passes under it. Set the archway height to say how tall a model can be.',
                },
                {
                    title: 'Buildings you can enter',
                    body: 'Turn on the building option for a piece and add doors and windows to its walls. A model inside stands on the floor and is seen only through those openings. Drag the dots on the walls to slide them, or use Show inside to look in.',
                },
                {
                    title: 'Special terrain',
                    body: 'For special terrain, paste its rules card text into the piece and say how many may be on the table. It is shown with the piece so everyone sees what it does.',
                },
                {
                    title: 'Table check',
                    body: 'The Terrain tab counts how much of the table is covered (aim for 45 to 65 percent) and how many climbable pieces are Ht 2 or more (aim for 3 to 8). The Table check below it follows the Gaining Grounds guidelines once a deployment is chosen.',
                },
                {
                    title: 'Saving',
                    body: 'In the sandbox, terrain is kept on this device; use Save table on the Table tab to keep it in My tables and share it. In a game, terrain is saved with the game and the other player sees changes.',
                },
            ],
        },
        {
            id: 'deploying',
            title: 'Deploying a game',
            intro: 'In a game played on the tabletop app, the crews are placed on the table before schemes are chosen, in the order the rulebook gives. A panel above the table says whose move it is.',
            items: [
                {
                    title: 'Attacker and defender',
                    body: "The attacker is red and the defender is blue, on the table and in the zones. The defender's zone is the blue one. The attacker chooses which zone is theirs: press Turn the zones until the zones sit the way you want. Either player can change the kind of deployment (Standard, Corner, Flank or Wedge) with the buttons in the Deployment panel, as long as no crew is being placed yet; the zones on the table change as you choose (for you and for the other player), and start again from their first position.",
                },
                {
                    title: 'Dividing the crew',
                    body: 'First the defender divides their crew into two groups. Until the groups are chosen no model can be moved: they are locked on the table. Tick the models to deploy second (each one you tick, and each group you point at, is ringed in yellow on the table so you can find it) and press the button, or tick none and press Keep the crew together. Then the attacker chooses which group is deployed first (Deploy this group first).',
                    image: {
                        src: 'tabletop/deploying.webp',
                        alt: 'The Deployment panel above the table as the defender sees it: a line saying what to do, a list of the crew with a tick box each, a button to divide the crew, and a Start without deploying button.',
                        callouts: [
                            'What is happening and whose move it is.',
                            'Tick the models to deploy second.',
                            'Divide the crew (or keep it together if none are ticked).',
                            'Start without deploying, if both players agree.',
                        ],
                    },
                },
                {
                    title: 'Placing the groups',
                    body: 'Placing goes defender, attacker, defender: the defender places the group chosen first, the attacker places their whole crew in the opposite zone, then the defender places the rest. Drag your models completely inside your zone. The line under the panel names any model that is not completely inside, and any model standing on the base of another model: Move to nearest legal spot moves those to a clear spot, still inside the zone where there is one. While a group is being placed its models are ringed in yellow on the table. Finished placing stays off until every model is inside. Only the group being placed can be moved, and only by the player placing it.',
                },
                {
                    title: 'Starting without deploying',
                    body: 'If the crews are already set up somewhere else, press Start without deploying. Both players need to press it. In a solo game one press is enough, and you do every part yourself.',
                },
                {
                    title: 'When deployment is finished',
                    body: 'After the last group is placed the panel offers Choose your scheme, which takes you back to the game to choose schemes. Then play starts.',
                },
            ],
        },
        {
            id: 'game',
            title: 'On the board of a game',
            intro: 'The board and the game tracker are the same game: health, activation, tokens and kills are shared.',
            items: [
                {
                    title: 'The turn bar',
                    body: 'Shows the turn, whose activation it is, and who picks initiative, with a Pass button. Right after one of your models ends its activation, an Accomplice button appears: use it when that model has the Accomplice ability, to keep the turn for the friendly model within 6 inches that activates next (it discards a card to do so). In tournament rounds the round clock shows too.',
                },
                {
                    title: 'Look back',
                    body: 'Use the Look back list to see the table as it stood at the end of an earlier turn: positions, markers, health and tokens, read only. Choose Now to come back.',
                },
                {
                    title: 'Reading a base',
                    body: "The base is filled with the model's faction colour, and the ring around its edge is its side (in a game the attacker's side is red and the defender's blue; in the practice table side A is blue and side B red). The ring just inside the edge is its health: one segment per wound (a smooth ring past 12, full all the way round at full health), red when it is low. Bases of 40 mm and up also show the number. Badges show tokens, activation and engagement; turn them off with Show status badges.",
                    image: {
                        src: 'tabletop/board.webp',
                        alt: 'Part of the table with four models: two with a red base and a blue ring and two with a blue base and a red ring, each with its name, a ring of health segments inside the edge and its health number.',
                        callouts: [
                            'The ring just inside the edge is health: one segment for each wound.',
                            "The ring outside the edge is the model's side.",
                            'Badges above the base show tokens and activation.',
                            'A red health ring means health is low.',
                        ],
                    },
                },
                {
                    title: 'Killing, Remains markers and soulstones',
                    body: 'Use Mark killed in a model\'s options. The crew gets a soulstone as in the game tracker, and a prompt offers the Remains marker: "Choose the spot" then press on the table and drag the marker inside the dashed line and let go (a plain click places it where you click), or "Place it for me". The marker shows green where it may stay and red where it may not. The marker is made before the model is removed, so it goes beside the model, touching its base, never under it. A model that replaces itself on death offers its replacements. A killed model loses its tokens, and its faded ghost is put away once its Remains marker is made; Show killed models (Table tab, under Surface and zones) keeps the ghosts on the table. A model with the Hastened token walks with +2 Sp.',
                },
                {
                    title: 'The right-click menu and pings',
                    body: 'Right-click a model for a quick menu: Health plus and minus, Add a token (the tokens your crews use come first, then everyday ones such as Burning and Slow, then the rest A to Z), Activated, Not activated, Mark killed, Replace, Bring to front and Send to back. Mark killed also opens that model in the side column. Right-click bare table to Add a marker here. Ping here in the menu, or Alt+click on the table, puts a ring on the table for a few seconds so your opponent can see what you mean. It shows on your own screen too, and works in a solo game.',
                },
                {
                    title: 'Replacing a model',
                    body: 'Use Replace on a model\'s row. The new model asks to be set down touching where the original stood: tap the side it should go on, or choose "Place it for me" or "Keep it here". The prompt stays until you answer it, even if you reload the page on the same device.',
                },
                {
                    title: 'Scheme targets',
                    body: "In a model or marker's Options, choose it as the scheme's model or marker. It is saved in your scheme notes, which only you can see.",
                },
                {
                    title: 'Upgrades and injuries',
                    body: "Use Upgrades on a model's row (on a phone it is in the row's menu) to attach or remove an upgrade: it is the same list and the same saving as the play screen, with your crew's own upgrades first. In a Campaign game there is also Attach Injury. You can only change the models you control.",
                },
            ],
        },
        {
            id: 'fate',
            title: 'The Fate deck',
            intro: 'Each player has a 54 card Fate deck. In a game the server keeps it, so nobody can see a hand that is not theirs. In the sandbox it is a practice deck.',
            items: [
                {
                    title: 'Opening it',
                    body: 'Press Fate deck. On a wide screen the button floats at the bottom left of the table area, just right of the sidebar so the menu stays reachable, in your accent colour (brighter while the deck is open), and the deck opens as a window above it that is as tall as the screen allows, clear of the card details; on a phone it opens as a sheet over the lower part of the screen, and the table above stays usable. Press the button or the X to minimise it, or Escape on a phone. In the sandbox the practice deck is kept on this device, so a refresh does not shuffle it away; resetting the table starts it afresh.',
                },
                {
                    title: 'Draw, discard and look',
                    body: 'Tap your deck to draw (it says so under it). Your hand sits in one row that fits the width: when there are many cards they overlap, and each shows its value and suit in its top corner, so nothing scrolls sideways. Tap a hand card for its menu (discard, and more). Tap your discard pile to look through it. "Up to" draws to your hand size; the minus and plus beside it lower the limit for a master or effect that shrinks your hand (plus goes up one past the limit, so "Up to 8" covers an Arcane Reservoir that is not entered yet; it is forgotten when the page reloads). In a game the limit already includes hand-size effects on the abilities in either crew, such as Arcane Reservoir (+1 to its owner) and Unseen Manipulator (-1 to the opponent), and a line under your hand says so. In the sandbox the limit follows the living models on the table in the same way: the Hollow Waifs with Arcane Reservoir make that side a hand of 8, and a model marked as killed stops counting. "Start phase" (under Effects) runs the discard-then-draw routine; it also comes up by itself, with your hand, when a new turn begins, so you can tap what to discard and draw up to your limit (close it to leave your hand as it is), and its box "Shuffle my discard pile into the deck first" puts the discard back in and shuffles before you draw (the rules do this at the end of the turn). Shuffle puts your discard pile back into your deck. Effects, under the mat, has Look at top: choose "my deck" or the other player\'s deck (Glimpse, Intuition and the like), look at that many cards, and put each on the top, the bottom or the discard pile (your own deck can also send one to your hand). Nothing is told to the other player except what reaches the discard pile and how many cards you looked at. In the practice deck, Undo takes back the last thing you did to it: a draw, a flip, a discard, a shuffle. When a flip has its result, the other cards you flipped are dimmed, and Done discards them all with it. After a flip from a model\'s options, the Fate mat scrolls into view if it is open but off screen.',
                    image: {
                        src: 'tabletop/fate-deck.webp',
                        alt: "The Fate deck: the other player's strip, your deck and discard pile, the flip controls, a hand of two cards, and the Up to and Start phase buttons.",
                        callouts: ['Your deck: tap to draw.', 'Flip.', 'A card in your hand: tap for its menu.'],
                    },
                },
                {
                    title: 'Flipping',
                    body: "Set + or - for a positive or negative flip and press Flip. The conflict is shared: your flips are on the left and the other player's on the right, and both players' columns are always there, so a flip made by the other side does not move yours, and the decks are labelled My deck and Opp deck. On a flip made from the Options of a model, Cheat Fate… opens the hands to cheat from (they are open already in an opposed duel). Choose the result card; a Red Joker lets you name its suit. Flipping again replaces your earlier flip: its cards go to the discard pile (the other player's flip stays, and so does one that is half of an opposed duel whose other half is still open). Label a flip to say what it is for, or flip from a model's Options so its result is drawn beside it.",
                },
                {
                    title: 'Cheating Fate',
                    body: 'After a result is chosen, a player may cheat by replacing it with a card from their hand: tap a hand card, then Cheat. Each player gets one chance per flip; Pass skips yours. A flip made from the Options of a model shows your hand right there, with Cheat and Pass, so you do not have to look for it on the Fate mat. When the other player shows you their hand, it follows what leaves it: cards they discard, or that you make them discard at random, are taken out of what you see.',
                },
                {
                    title: 'Opposed duels',
                    body: 'For an opposed duel, flip as the attacker and have the other player flip as the resister. Each enters their total. The table then follows the cheating order for you: the lowest total first, the resister on a tie, then the other player. In a duel you cheat only your own result, with a card from your own hand; the opponent result has no cheat button for you.',
                },
            ],
        },
    ],
    shortcuts: [
        {
            title: 'The table: models',
            note: 'Tab to the table (it shows a ring when it has focus), or click a model. Choose a model with the bracket keys.',
            shortcuts: [
                { keys: ['[', ']'], does: 'Choose the previous or next model. The note under the table says which one, and its options open.' },
                {
                    keys: ['←', '→', '↑', '↓'],
                    does: 'Move the chosen model 0.5 inch. The same movement rules, notes and saving apply as for a drag.',
                },
                { keys: ['Shift', '+ arrow'], does: 'Move it 0.1 inch.' },
                { keys: ['Alt', '+ arrow'], does: 'Move it 2 inches.' },
                { keys: ['G'], does: 'Turn Sight guidelines on for the chosen model, or off again (when no model is chosen, it turns them off).' },
                {
                    keys: ['Esc'],
                    does: 'In a Step move, put the model back where it began. Otherwise, let go of the chosen model; press it again to turn Sight guidelines off.',
                },
                {
                    keys: ['Ctrl', '+ Z'],
                    does: 'Put the last moved model back where it was, or bring back the last model you marked killed (the Undo button above the table does the same). In the Terrain tab it takes back the last terrain change.',
                },
                {
                    keys: ['Delete'],
                    does: 'Pick up the chosen marker or Remains marker. In a game, a chosen model is marked killed instead (Bring it back in its options undoes it). Every piece in a picked group goes too.',
                },
                { keys: ['Ctrl', '+ D'], does: 'Make another of the chosen marker, set just beside it.' },
                { keys: ['?'], does: 'Open this help.' },
            ],
        },
        {
            title: 'The table: terrain',
            note: 'On the Terrain tab, the same table focus applies.',
            shortcuts: [
                { keys: ['[', ']'], does: 'Choose the previous or next piece of terrain.' },
                { keys: ['←', '→', '↑', '↓'], does: 'Move the chosen piece 0.5 inch (hold Alt for 2 inches).' },
                { keys: [',', '.'], does: 'Turn the piece 15 degrees anticlockwise or clockwise.' },
                { keys: ['Delete'], does: 'Remove the piece. Undo brings it back.' },
                { keys: ['Esc'], does: 'Let go of the piece.' },
            ],
        },
        {
            title: 'Tabs, sheets and dialogs',
            shortcuts: [
                { keys: ['←', '→'], does: 'Switch between the Models and Terrain tabs while a tab has focus.' },
                { keys: ['Esc'], does: 'Close a dialog, a menu, or the Fate sheet on a phone (focus goes back to the Fate button).' },
                {
                    keys: ['Tab', 'Shift + Tab'],
                    does: 'Move between controls. Every control on the board and in the Fate deck can be reached and used from the keyboard.',
                },
            ],
        },
        {
            title: 'Mouse and touch',
            shortcuts: [
                { keys: ['Wheel'], does: 'Zoom the table. On a phone, pinch.' },
                {
                    keys: ['Drag'],
                    does: 'Drag a model or terrain piece to move it. With a mouse, dragging empty table in the Models tab draws a box that picks every model and marker inside it (the bar then offers Activated, Not activated and Let go; Escape lets them go). On a touch screen, dragging empty table moves the view.',
                },
                {
                    keys: ['Shift + drag'],
                    does: 'On empty table, draw a box that picks only the models you may move (your own crew), for the same bulk flags.',
                },
                {
                    keys: ['Right button + drag', 'Space + drag', 'Middle button + drag'],
                    does: 'Move the view, even with Sight guidelines or the ruler on or a box being drawn. Right-drag is the quick way to pan a zoomed table.',
                },
                {
                    keys: ['Click'],
                    does: 'Choose a model. Click empty table to let go of it (not while Sight guidelines are on), or to place a model that is waiting to be set down. Dragging empty table with a mouse draws a pick box; on a touch screen it moves the view and keeps the model chosen.',
                },
            ],
        },
    ],
};

export default tabletop;
