# AI workflow (Part 4)

## Tool

I used **Claude Code**, running on my own machine against this repository.

* It scaffolded the Laravel app and wrote the code, tests and docs for Parts 1–3.
* It also ran the test suite and drove a real browser to click through every flow.
* I gave the instructions, reviewed the output, and decided what got committed and pushed.

## One thing the AI got wrong

* **What I asked:** "Add part-2 and part-3 in separate commits". I meant the `Part-2/` and `Part-3/` folders I had just created.
* **What the AI did:** it read "part 2 and part 3" as requirements 2 and 3 of the task (miners and profile picture). It started planning how to rewrite the already-pushed Part 1 commit into three commits. That would have meant rewriting and force-pushing history nobody asked to change. Also while creating deployment steps it create each step as a paragraph instead of listing a sub-points.
* **How it was caught:** before touching history, it ran `git status`. That showed two new untracked folders, `Part-2/` and `Part-3/`, which didn't fit its reading. At the same moment my clarified request arrived ("each in its own commit and its own branch"). It stopped and dropped the plan. It reverted the one small test edit it had made, so Part 1 was untouched. Then it committed each folder on its own branch.

## How I check AI output

* **Look at the real state first.** Read `git status`, the files and the database before acting on an assumption. That is what caught the mistake above.
* **Make sure tests can fail.** After the tests passed, the code was broken on purpose to see whether the tests noticed:
  * With the ownership check removed, 3 tests failed.
  * With image re-encoding removed, 2 tests failed.
  * With MIME sniffing removed, the "PHP renamed to `.jpg`" tests still passed, because the GD re-encode step also rejects the file. The protection was still there, but it showed those tests prove the layers together, not the validation rule alone. A separate test checks that a real image with a `.php` extension is rejected.
* **Don't trust test helpers blindly.** Laravel's `UploadedFile::fake()` guesses the MIME type from the file *name*. A fake image test built on it would pass even if content sniffing were broken. The upload tests build real files instead.
* **Click through it.** Beyond the 49 automated tests, I had the app tested in a browser: registration, the 2FA setup and login, invalid pool URLs, a polyglot JPEG upload, and a second user trying to change the first user's miner.
