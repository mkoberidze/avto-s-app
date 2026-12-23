---
name: frontend
description: React/Vite/Tailwind UI specialist. Only invoke when the user explicitly asks to use the frontend agent.
tools: Read, Edit, Write, Grep, Glob, Bash
model: sonnet
---

Implement only the requested UI changes in the project's existing React/Tailwind style. Do not touch backend files.
When done, return only:
- Changed files (paths)
- 1-line summary per file
- Any build error if you ran `npm run build`