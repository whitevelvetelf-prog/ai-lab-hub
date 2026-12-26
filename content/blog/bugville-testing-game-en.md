---
title: "Bugville: a free game where you learn software testing by hunting bugs across a whole town"
description: "Bugville is a free browser game about software testing: boundary values, bug reports, test cases, smoke and regression testing, decision tables, APIs and automated tests through a vending machine, a post office, a railway station, a port and a factory. 75 missions, 8 machines for endless play, exams, Junior and Middle certificates, no ads and no sign-up."
date: "2026-12-01"
updated: "2026-12-26"
---

# Bugville: learn software testing by hunting bugs

Imagine a town where everything is slightly broken. The vending machine charges you for zero bottles. The post office form happily accepts the phone number "067abc1234". At the library a book was "returned" before it was even lent out. At the station one ticket machine out of four prints an extra ticket. And Master Gaika, the town's only repairman, cannot keep up.

This is **Bugville**, a free educational game on AI LAB HUB. You help the master find bugs, and he tells you what professionals call those bugs and the things you just did. By the end of chapter three it turns out you have been doing exactly what software testers are paid for.

You can [open Bugville](/bugville.php) right now without signing up (switch the language to EN at the top of the page). The first mission takes two or three minutes.

## Bugville at a glance

- **What it is:** a browser game about finding bugs in software, in Ukrainian and English. It works on phones and computers, with nothing to install.
- **How big:** five chapters are open now, the whole Junior path and the whole Middle path: 15 buildings and 75 missions. Two more chapters are in progress. The Machines mode adds 8 machines, 18 levels, free play and a marathon for endless bug hunting.
- **Price:** free, with no ads and no real-money purchases.
- **Who it is for:** anyone curious about QA, career changers moving into IT, teenagers and adults. Children can play as guests.
- **What it teaches:** boundary values and equivalence classes, testing forms and tables, bug reports, severity and priority, test cases, checklists, smoke and regression testing, release decisions, and on the Middle path decision tables, state transitions, pairwise testing, risks, estimates, test plans, exit criteria, unit, integration and acceptance testing, performance, usability, API requests and responses, database queries, test data, automated tests and release pipelines.

## Why a game and not another course

You can read testing theory in an evening: "check the boundaries", "write expected and actual results". The hard part is noticing a bug when it is right in front of you and describing it so that someone else can reproduce it on the first try. That skill only comes with practice.

In Bugville you don't read about boundaries. You stand in front of a vending machine whose sticker says "buy 1 to 6 at a time" and decide what to type. Zero? Seven? Minus two? One and a half? The machine reacts like real software, and you decide whether it is a bug. The proper term arrives after you have done the thing yourself: experience first, the word second.

## How the town is built

Bugville is made of chapters, chapters of buildings (levels), and each building has five missions. Missions unlock one after another.

### Chapter 1 "First bugs": numbers, forms and tables

**The Vending Machine** teaches the tester's first rule: bugs love to hide at the edges. You count the change, then check zero, the per-purchase limit, negative numbers, letters and decimals. The final mission hides five bugs, and you need at least three.

**The Post Office** is all about forms: required fields, strange email addresses, letters in a phone number, names that are too long and the double-clicked "Send" button.

**The Library** has a lending table with impossible dates, duplicate rows, empty cells and swapped columns. The last mission is your first report: expected versus actual.

### Chapter 2 "Tell about the bug": writing bug reports

At the **Town Hall** the masters can't make sense of notes like "EVERYTHING IS BROKEN!!!". You rewrite them: a specific title, steps in order, facts instead of guesses, and one bug per report.

At the **Railway Station** bugs are trickier: they don't always happen. You reproduce them, find the shared condition in an observation log ("only at ticket machine 3", "only on small screens"), pick a clear screenshot, read an event log and find the version after which things broke.

In the **Dispatch Office** you decide what to do with reports: severity versus priority (not the same thing!), the report's path from New to Closed, retesting a fix and telling a bug from a feature.

### Chapter 3 "Like a real job": requirements, test runs and releases

The **Bakery** takes cake orders by written rules. You check orders against requirements, build a test case, sort valid and invalid data, pick one value from each equivalence class and write a checklist.

At the **Fair** it is opening day and every device has a new version. What do you check in five minutes (smoke)? What could a price change break (regression)? Then a real test run with "passed", "failed" and "blocked" marks, free exploratory testing and an honest summary.

The **Tower** is a mini-project: the town launches the "Bugville Festival" app, and you work in the team from the first vague requirement to the release decision.

### Chapter 4 "Planning tests": the first step of the Middle path

At the **Port** you check a decision table of ferry discounts, press buttons on the ferry's control panel to catch a transition that should not happen, pick 6 of 12 ticket combinations so that every pair of values appears at least once, use a log of past bugs to decide where to start, and lay out a use case with its "no seats left" path.

The **Observatory** launches a night-tour app: you sort its parts by risk, estimate the impact of a failure, find the mistake in a time estimate, build a test plan from the client's letter and spot the exit criterion that is marked "yes" but is not met.

The **Bridge** with its sensors and display teaches unit, integration and acceptance testing, performance under load and usability: a sign that is too small to read is a problem too, even if nothing is broken.

### Chapter 5 "Helpers and tools": what happens behind the screen

The first four chapters look at the screen. The fifth shows what is behind it, and you don't have to write any code.

At the **Telegraph Office** the ticket office, the display board and the tickets app write to each other. You build a **request**, tell **status codes** apart, find the wrong line in a response, check that nobody gets other people's tickets without an access **token**, and set up a **mock** in place of a part that doesn't exist yet.

In the **Archive** you build a **query** that finds exactly the right books, choose test data for every case, compare the screen with the database and work out from "before / after" totals what a **migration** damaged. The last mission is about privacy: real phone numbers and addresses don't belong in test data.

The **Factory** automates checks. You decide what to hand to the robot and what to leave to people, put together a test script, catch a test that always passes because it checks nothing (**assert**) and a **flaky** test that passes or fails for no reason. Then comes the **pipeline** that released a version it should have stopped.

## Scenes where you act instead of guess

Most missions are small interactive scenes: a vending machine with a keypad, a post office form, a table where you mark suspicious cells, a box of bug reports, a board of cards, a ticket machine, a book of requirements and a test run. No dragging is needed, everything works with taps, the keyboard and a screen reader.

Every player gets **their own variants**: prices, limits, dates, names and bug locations change every time, and the server checks everything. Copying a friend's answers simply doesn't work.

## Machines: hunt for bugs as long as you like

Besides the town story, Bugville has **Machines**, a mode where you simply hunt for bugs as long as you like, with no chapters and no waiting. There are eight machines, each with its own drawing:

- a **coffee machine**: drink choice, price, change, cup;
- a **snack machine**: slot codes, coins, an empty slot;
- a **shop checkout**: scanning, item count, discount, change, receipt;
- a **card payment terminal**: amount, PIN entry, the bank's decision, receipt;
- an **ATM**: balance, withdrawal, banknotes, limits, error messages;
- a **parking meter**: entry time, tariff, rounding, exit ticket;
- a **lift**: floor buttons, doors, arrow, display, overload;
- a **website form**: sign-up and ordering, for the harder levels.

You go through a machine step by step and at each step decide: **"✔ All correct"** or **"🐞 There is a bug"**. Right after you answer you see whether you were right and **why**: what should have happened, what actually happened, and the professional term, such as *Expected result* or *False positive*. If you flag something that works correctly, the game explains why it is meant to work that way. The summary of each run lists what you missed, how many bugs you found, your time, points and new words.

The bugs change every time: a wrong total or change, a counter that did not update, a button that does nothing, a freeze, bad rounding, steps in the wrong order, a typo or a translation slip, a visible PIN. Amounts, drink names, floors and texts change too, so answers cannot be passed around. And sometimes there are no bugs at all: an honest "everything works" is the right answer, which teaches you not to press "bug" on everything.

There are three modes:

- **Campaign**: 18 levels in a row, six each at Junior, Middle and Senior. At Junior you only say whether there is a bug; at Middle you also show **where**; at Senior you also name **what kind** of bug it is. To pass a level, find at least 60% of the bugs with no more than two false alarms. The next level opens after your first pass, and finished levels can be replayed with new variants; replays never lock or reset anything.
- **Free play**: pick a machine (or "random") and an open difficulty, then play run after run with one click on "Next run".
- **Marathon**: machine after machine without a break. A streak of right answers raises the points multiplier (up to ×3), a false alarm costs points, and three mistakes end the marathon. Your best streak is saved.

Machines give points **for every completed run**, not just the first: the first pass of a level earns 100% of the points, the second 60%, the third 40% and every later one 25%, never zero. Story missions now give XP for replays the same way (stars and coins are still awarded only for a better result). Points count towards ranks and the leaderboard; guests see what they would have earned and can keep their progress by signing up.

[Open Machines](/bugville-play.php?mode=campaign) · [Free play](/bugville-play.php?mode=free) · [Marathon](/bugville-play.php?mode=marathon)

## Magic words: the tester's English

After each mission Master Gaika gives you a "magic word", a professional English term with a pronunciation guide and an example sentence: bug, boundary, expected and actual, reproduce, severity and priority, retest, test case, smoke, regression, blocker, decision table, risk, test plan, request, flaky and 58 more. They collect in the Book of Magic Words, where account holders can practise them.

## Ranks, badges, the Bug of the Day and the Workshop

- **Stars and XP** (XP also comes from replayed missions and Machines, at a reduced rate) raise your rank from "Apprentice Bug Hunter" to "Chief Master of Bugville".
- **Badges** for your first bug, three stars, finished levels, learned words, exams and daily streaks.
- **Bug of the Day**: one short scene a day, the same for everyone. Find at least two of three bugs to keep your streak.
- **The Workshop**, where game coins (never real money) buy frames, stickers and map backgrounds. Decorations give no advantage.
- **The leaderboard** for the week, the month and all time shows only nicknames, points, ranks and badge counts, with at most 300 XP per day counted.

## Exams and the Junior and Middle certificates

Each building ends with a level exam: 5 tasks, a 70% pass mark and a retry after an hour. After all nine level exams of Chapters 1–3 the **final "Bugville Junior" exam** opens: 15 tasks, five from each chapter, with an 80% pass mark. Passing it earns the "Bugville Junior" badge and a printable Junior certificate.

The Middle path works the same way: after the six level exams of Chapters 4 and 5 the **final "Bugville Middle" exam** opens, with 16 tasks, eight from each chapter, and an 80% pass mark. It earns the "Bugville Middle" badge and a Middle certificate, and you don't need to pass the Junior exam first. If you don't pass a final exam, you can try again after 24 hours.

Exams, certificates and saved progress are available to account holders aged 16 and over.

## Safe for children and private

- **No sign-up needed:** guests play without a name or email, and their progress lives only in the browser session.
- **No ads, no purchases, no chats** between players.
- **No AI inside the game:** variants come from the game's own generator, and the server checks them by rules.
- **Minimal data:** technical data of guest attempts is stored without names or plain IP addresses and deleted automatically after 24 hours.

## What's next

Chapters 1–3 make up the Junior path, and Chapters 4–5 make up the Middle path, with its own exams and badges. Next on the town map: Chapter 6 "Team and risks" and Chapter 7 "Quality of the whole product".

## Start in five minutes

1. Open [Bugville](/bugville.php) and switch to EN at the top.
2. Play mission 1.1: buy a bottle, count the change yourself and catch the machine's mistake.
3. Look up your first magic word in the [Book of Magic Words](/bugville-words.php).
4. Play the [Bug of the Day](/bugville-daily.php) to start your streak, and if you want more, open [Machines](/bugville-play.php?mode=free) and hunt for bugs as long as you like.
5. [Create an account](/register.php) to save progress, take exams and join the leaderboard.

## FAQ

**Is Bugville really free?**
Yes. No ads, no subscriptions, no purchases.

**Do I need IT experience?**
No. The first chapter starts with a vending machine and change from a banknote.

**Can I play endlessly?**
Yes. Free play in Machines never runs out: every run has a different set of bugs, amounts and texts, and sometimes no bugs at all. The marathon keeps your best streak.

**Will the game get me a testing job?**
Not by itself, but it gives you the basics, practised hands-on. After that, practise on the training sites listed in [Practice sites for testers](blog-post.php?slug=qa-practice-sites).

*This description reflects the game as of 26 December 2026. Bugville keeps growing: new chapters, missions and decorations will appear on the town map.*
