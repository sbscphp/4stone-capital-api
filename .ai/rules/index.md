# Project Rules Index

Before planning or editing, find every row whose globs match the file's path and read that rule file. `general.md` applies to all PHP under `app/`; read it together with the more specific file.

These rules are defaults, not a straitjacket. When a sibling file already follows a pattern that is different, match the sibling. When a rule doesn't fit the task, deviate and say why in the PR or summary.

| Applies to                        | Rule file                 |
| --------------------------------- | ------------------------- |
| app/\*\*                          | .ai/rules/general.md      |
| app/Http/Controllers/\*\*         | .ai/rules/controllers.md, .ai/rules/authorization.md |
| app/Http/Requests/\*\*            | .ai/rules/requests.md     |
| app/Http/Resources/\*\*           | .ai/rules/resources.md    |
| app/Models/\*\*                   | .ai/rules/models.md       |
| app/Services/\*\*                 | .ai/rules/services.md     |
| app/Services/External/\*\*, config/services.php | .ai/rules/integrations.md |
| app/Jobs/\*\*                     | .ai/rules/jobs.md         |
| app/Enums/\*\*                    | .ai/rules/enums.md        |
| app/Console/Commands/\*\*         | .ai/rules/commands.md     |
| database/migrations/\*\*          | .ai/rules/migrations.md   |
| routes/\*\*                       | .ai/rules/routes.md, .ai/rules/authorization.md |
| app/Policies/\*\*, app/Http/Middleware/\*\*, app/Providers/\*\* | .ai/rules/authorization.md |

Generic Laravel guidance (N+1, caching, security, and so on) lives in the `laravel-best-practices` skill. These rule files record the decisions specific to this project.
