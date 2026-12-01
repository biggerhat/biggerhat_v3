/**
 * Help for battle reports (/battle-reports): a player's written account of a game. About how the pages work, in the words on their screens.
 * When the pages change, change this (docs/features/help.md). The moderators' side has its own short section.
 */
import type { HelpTopic } from '../types.ts';

const battleReports: HelpTopic = {
    slug: 'battle-reports',
    title: 'Battle reports',
    summary: 'Write up a game you played, with photos and the scoreboard, and share it with the community once a moderator has read it.',
    route: 'battle-reports.index',
    sections: [
        {
            id: 'start',
            title: 'Writing a report',
            intro: 'You need an account. A report is private until you ask for it to be public, and nobody else can open it before then.',
            items: [
                {
                    title: 'Where to start',
                    body: 'On a finished game, press Write a battle report: it is on the game summary and on a logged game, and the pen beside each game in your Game Tracker list does the same (it shows as Edit once you have written one). Battle reports in the sidebar (under Community) and the Battle reports button at the top of the Game Tracker page open the list, where Write a report starts one with no game.',
                },
                {
                    title: 'The game and the title',
                    body: 'Pick the game under The game it is about: your finished games, from the tracker or logged by hand, and rounds you played in finished tournaments that were not tracked. If it is not there, Log a game first. The title fills in from the game and you can change it. A game has one report from you; a game that already has one says "(has a report)". A report can also be about no game at all.',
                    image: {
                        src: 'battle-reports/form.webp',
                        alt: 'The Write a battle report form: a title box, the game it is about, the crew you played, the editor with two lines of text, three switches and the Save report button.',
                        callouts: [
                            'The title. It fills in from the game, and you can change it.',
                            'The game it is about: pick one of your finished games.',
                            'The crew you played: one of your Crew Builder lists, or no crew list.',
                            'The editor, where you write the report and add photos.',
                            "Show the game's scoreboard above the report.",
                            'Let readers comment.',
                            'Ask to make this report public: a moderator reads it first.',
                            'Save report.',
                        ],
                    },
                },
                {
                    title: 'The editor',
                    body: 'Headings, bold, italic, underline, strike, highlight, lists, quotes, links, tables, alignment and the game symbols work as in articles, and the image button adds a photo (up to 5 MB, JPG, PNG, GIF or WebP). Links to other pages and the card embeds the articles have are left out of reports. A report has a length limit; if it is too long you are asked to shorten it or split it in two.',
                },
                {
                    title: 'The crew you played',
                    body: 'Under The crew you played, pick one of your crew lists from the Crew Builder. Readers see its master and models, not the crew\'s name or notes, and it follows the list if you change it. "No crew list" leaves it out.',
                },
                {
                    title: 'The scoreboard',
                    body: "Above your text a report shows the players, factions, masters and points of the game it is about. Turn off Show the game's scoreboard above the report to show only your text. It needs a game picked.",
                },
                {
                    title: 'Saving',
                    body: "Press Save report: you come back to the report, and Edit changes it. Cancel leaves without saving. Edit and Delete are on the report's page; if you delete the game instead, the report stays.",
                },
            ],
        },
        {
            id: 'public',
            title: 'Making it public',
            intro: 'Reports are read by a moderator before anyone else sees them, so what is public is what they read.',
            items: [
                {
                    title: 'Asking',
                    body: 'Turn on Ask to make this report public and save. The report shows as Waiting for a moderator and you are told when they decide. Once approved it is listed on the Battle reports page and anyone with the link can read it; it is also listed on your stats page. Turn the switch off at any time to take it back to private.',
                },
                {
                    title: 'If it is not approved',
                    body: "You see the moderator's reason on the report, and it stays yours. Change it and save to ask again, or press Ask for a second look to send it back to them once, with your reason, without changing it.",
                },
                {
                    title: 'Editing a public report',
                    body: 'Fixing typos or adding a few words keeps an approved report public. A new image or link, a new title or game, showing a scoreboard that was hidden, or a lot of new text sends it back to a moderator, and it is hidden until they approve it again. Changes are measured against the text they approved, so many small edits cannot add up to a rewrite.',
                },
                {
                    title: 'Trusted writers',
                    body: 'Once moderators have approved three of your reports and turned none down, your reports go public as soon as you ask. A moderator can still take any report down, and a take-down ends that.',
                },
            ],
        },
        {
            id: 'reading',
            title: 'Reading and talking about reports',
            intro: 'The Battle reports page lists public reports, newest first, 12 to a page. Your own reports, drafts included, are listed above them under Yours.',
            items: [
                {
                    title: 'Finding one',
                    body: "Search by title or writer above the list. Each card shows the title, the writer, the date, the start of the text and the game it is about; the writer's name opens their stats.",
                },
                {
                    title: 'Comments and Nice report',
                    body: 'On a public report, signed-in readers can leave a comment and press Nice report (press it again to take it back). The writer is told about comments. Let readers comment turns comments off for your report; you can remove any comment under it, and so can the moderators.',
                    image: {
                        src: 'battle-reports/report.webp',
                        alt: "A public battle report: the game's scoreboard and the crew list above the text, then a Nice report button, one comment and a box to add another.",
                        callouts: [
                            'Nice report, with the count of readers who pressed it. Press it again to take it back.',
                            'A comment under the report. Its writer and the report writer can remove it.',
                            'The box for your own comment.',
                            'Report this, for a report that should not be public.',
                        ],
                    },
                },
                {
                    title: 'Reporting a report',
                    body: 'If a public report by someone else should not be there, press Report this under it and say why. A moderator reads it; you can report a report once.',
                },
            ],
        },
        {
            id: 'moderators',
            title: 'For moderators',
            intro: 'Users with the approve battle reports permission, and super admins, see Battle Reports under Content in the admin area.',
            items: [
                {
                    title: 'The queue',
                    body: 'Waiting lists the reports writers asked to make public, oldest first; Reported lists public reports readers flagged; Public and Not approved are the decisions made. Open a report with its title to read it as the writer wrote it. You cannot approve your own report (a super admin can).',
                    image: {
                        src: 'battle-reports/queue.webp',
                        alt: 'The moderators queue: four tabs (Waiting, Reported, Public, Not approved) and one waiting report with the start of its text, an Approve button, a reason box and a Do not approve button.',
                        callouts: [
                            'Waiting: reports writers asked to make public.',
                            'Reported: public reports that readers flagged.',
                            'Approve makes the report public and tells the writer.',
                            'Do not approve, with the reason in the box beside it, which the writer sees.',
                        ],
                    },
                },
                {
                    title: 'Deciding',
                    body: "Approve makes the report public and tells the writer. Do not approve takes a reason the writer sees. If the writer changed the report after you opened the queue, Approve is refused: reload the queue and read it again. A public report can be taken down with the same box, and Leave it public on a reported report dismisses the reports against it. Each writer's earlier decisions are shown with the report.",
                },
            ],
        },
    ],
};

export default battleReports;
