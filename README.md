# LearnPress---Evaluation-Report
A LearnPress addon to export evaluation reports for quizzes and assignments
=== LearnPress - Evaluation Report ===
Contributors: iftc-developer
Tags: learnpress, gradebook, report, export, csv
Requires at least: 5.8
Tested up to: 6.5
Stable tag: 4.2.0
Requires PHP: 7.0
License: GPLv2 or later

Export numeric grades (points) for LearnPress quizzes and assignments to an Excel-friendly CSV.

== Description ==

This add-on adds an **Evaluation Report** page inside the LearnPress admin menu.
You can export:

- Student name + email
- Course
- Quiz / Assignment title
- Grade (points)
- Max points (optional)
- Percent (optional)

The export is a **CSV** (UTF‑8 with BOM) so it opens correctly in Microsoft Excel.

== Installation ==

1. Upload the plugin ZIP in WordPress: Plugins > Add New > Upload Plugin.
2. Activate.
3. Go to LearnPress > Evaluation Report.
4. Choose a course (or All courses) and click **Download CSV**.

== Developer Hooks ==

Filter item types:

- `learnpress/evaluation-report/item-types`

Customize grade extraction:

- `learnpress/evaluation-report/extract-grade`

== Notes ==

If assignment grades appear blank, enable **Include raw result JSON (debug)** and inspect the JSON keys.
Then you can map your own keys using the `learnpress/evaluation-report/extract-grade` filter.


= 4.1.0 =
* Add export of quiz questions, choices, and correct answers to CSV.
