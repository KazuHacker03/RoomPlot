# Role Access and Subject Picker Design

- **Intent:** Simplify access to the staff sign-in and make access requests role-aware; remove student access and clarify professor-subject assignments.
- **Goals:** No student login/account/request role; Dean requests select a School; Program Chair and Professor requests select a Program; approved accounts inherit the selected/derived school; professor subject assignments remain multi-select and are presented as readable, responsive cards.
- **Non-goals:** No changes to schedule permissions, email delivery, or professor/subject data model.
- **Approach:** Use existing PHP forms, database columns, and CSS. Store the request's selected School or Program code in the existing `access_requests.department` column; derive the school from the selected program during approval. Restyle existing subject checkboxes without adding a dependency.
- **Alternatives:** Keep Student but hide its login (leaves unused accounts/role paths); replace checkbox selection with single select (breaks multiple-subject assignment); add new request columns (unneeded because one field is role-dependent).
- **Constraints:** Keep current stable URLs and project structure; no email sender; do not rebuild the DB as part of this change.
- **Calls:** Delete the seeded student from the live `roomplot` DB and canonical SQL seed; do not delete any other users or data.
