# Obsidian memory

## Vault identity

- Vault root: `<vault-root>`. Supply it at run time. Never hardcode a real vault root in a
  tracked file.
- Managed notes live in `<vault-root>\PHP Papyrus`. Every vault note written for this project
  goes in that folder and nowhere else.
- `Welcome.md`, `.obsidian`, `Papyrus Project`, `Marquee Project`, and the existing tracked
  repository docs are read only for this work. Do not modify, rename, or delete them.
- The repository is authoritative for code, tests, decisions, and evidence documents. The vault
  holds distilled context only: short notes that point back to a repository document, a commit,
  or a recorded session. When a note and the repository disagree, the repository wins. The vault
  is a map, not a second source of truth.
- Do not record secrets, credentials, Suwayomi passwords, tokens, real user names, real home
  paths, addresses, IP addresses, or reader data in any note. Use placeholders such as
  `<vault-root>` and `C:\Users\<you>` instead. Never ask the owner for a Suwayomi password.

## Retrieval procedure

1. Read `PHP Papyrus/00 Index.md` as the hub, or grep `PHP Papyrus/index.json` for a keyword
   such as `release`, `gate`, `translation`, `signing`, `suwayomi`, `cleanup`, `tree`, or
   `handover`.
2. Select only the notes whose title, tags, or one line summary match the question.
3. Open those matching notes one at a time. Follow a wiki link only when the linked detail is
   needed.
4. Never bulk load the folder. Do not read all notes, do not concatenate the folder, and do not
   treat the vault as a document to ingest in full.
5. Check the note `updated` date and its `source` and `evidence` fields. Read the cited
   repository document, commit, or recorded session before relying on a claim.

## Write back procedure

Grep the vault index before citing any slice. Write back one note per accepted slice before that
slice closes. Never batch vault writes to the end of a session or a group of slices. A slice is not
done until the repository document, the vault note, and the readback all exist. Never write a note
for speculative work or for a claim that has not been accepted. Also update the relevant repository
document when state changes. The vault and the docs are both kept current, and a note must agree
with the document it cites. Use the vault as the primary way to keep lead context lean: read the
index, select matching notes, and never bulk load the folder.

Each note must have:

- a stable `id` in lowercase kebab case, reused when the note is updated;
- a title that matches the note filename and wiki link target;
- tags for keyword retrieval;
- a one line summary;
- a `source` field naming a repository document, commit, command, or recorded session;
- an `evidence` field naming a repository path, a commit, or a session id, never a real user
  home path;
- an `updated` date in `YYYY-MM-DD` form;
- wiki links to the hub `[[00 Index]]` and to the correct cluster note.

The six clusters are `[[Cluster Project state]]`, `[[Cluster Verification evidence]]`,
`[[Cluster Translation plan]]`, `[[Cluster Feature decisions]]`, `[[Cluster Release status]]`,
and `[[Cluster Backlog and approvals]]`.

A write back also adds or updates one entry in `index.json` and one row in the hub topic map.
Use `tools/vault-note-php.ps1` for all three edits. `-VaultPath` is mandatory and has no
hardcoded default. `-Cluster` defaults to `Cluster Project state`. Paths in `index.json` and in
hub rows read `PHP Papyrus/<filename>.md`. The helper is idempotent: running it again with the
same inputs leaves the same bytes. It refuses to overwrite an existing note unless `-Force` is
given. It checks wiki links, JSON round trip, and id uniqueness, and prints
`wiki links checked: <count>` plus `index.json parse: ok`. Use `-DryRun` first to see the plan
without writing.

Example, with the real vault root substituted at run time:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File tools/vault-note-php.ps1 `
  -VaultPath '<vault-root>' -NoteId current-tree-state -Title 'Current tree state' `
  -Tags @('project','state','commit','version') `
  -Summary 'Local main at a9b0a36, ahead 1 of origin/main, VERSION 1.7.1.' `
  -Source 'git status; git rev-parse; VERSION readback' -Evidence 'a9b0a36; VERSION' `
  -Cluster 'Cluster Project state' -DryRun
```

Remove `-DryRun` to apply the same plan. Always test the helper against a scratch vault root
under the approved local temp area before using it on the real vault. Build a scratch
`PHP Papyrus` folder with a minimal hub and `index.json`, run `-DryRun`, apply, run again to
confirm idempotency, and run one bad input to confirm the helper fails. Never test the helper
directly against the real vault before that scratch pass. Read every changed file back from
disk; an exit code alone is not proof.

## Closure rule

No closure claim may be written into a vault note for work that has not been approved and
verified. Record accepted slices and open gaps instead. Do not claim the community translation
path is open, do not claim the installer is signed, do not claim a phase or parity target is
closed, and do not claim a release gate passed without the recorded evidence. Read
`README.md` and `docs/RELEASE-STATUS.md` for current product state; stale anchors in `AGENTS.md`
are rules only, not current state.
