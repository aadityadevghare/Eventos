# Chatbot + Ollama Workflow Setup Guide (Mac / Windows / Linux)

This branch (`chatbot-workflow`) contains the **complete, standalone AI Chatbot workflow**:
- **Multilingual AI Assistant** (auto-detects & replies in the exact language/script typed or spoken: English, Marathi, Hindi, etc.)
- **Voice Input (Mic)** & **Polite / Soft Voice Output (`Listen` + Auto-Speak + browser/cloud voice selection)**
- **Native Ollama Local LLM Support** (no API key required!) + Gemini/OpenAI compatibility
- **Live Database Queries + Real PDF Report Exports** (Expense, Attendance, Participation, Results, Role/System stats respecting RBAC)
- **RBAC-Protected Event Design / Logo Studio** (multi-concept generator restricted to **Super Admin**, **College President**, and **Teacher**)

---

## 1. Quick Pull Commands (for Friend's Mac)

If you already cloned the repo:
```bash
git fetch origin
git checkout -b chatbot-workflow origin/chatbot-workflow
```
Or if you want just the chatbot commits merged into your current branch:
```bash
git fetch origin
git merge origin/chatbot-workflow
```

---

## 2. Ollama Setup on Mac

1. Make sure Ollama is running and you have a chat model pulled:
   ```bash
   ollama list
   # If empty, pull a fast multilingual-capable model:
   ollama pull llama3.2
   # Or for even stronger Marathi/Hindi/coding accuracy:
   ollama pull qwen2.5:7b
   ```
2. Check that Ollama responds locally:
   ```bash
   curl http://127.0.0.1:11434/api/tags
   ```

---

## 3. Configure `.env` in Project Root

Copy `env` to `.env` (if not already present) and add:
```ini
CI_ENVIRONMENT = development

app.aiProvider = 'ollama'
app.ollamaUrl = 'http://127.0.0.1:11434'
app.ollamaModel = 'llama3.2'
app.aiTimeout = 45
```
> **Note:** Even with `app.aiProvider = 'auto'` (and empty Gemini/OpenAI keys), `AIProviderService` automatically checks `http://127.0.0.1:11434` and `http://localhost:11434`, picks up your installed Ollama model, and routes chat completions through Ollama `/api/chat`.

---

## 4. Run Database & App on Mac

```bash
composer install
php spark migrate --all
php spark db:seed DatabaseSeeder
php -S 127.0.0.1:8080 -t public
# or:
php spark serve --host 127.0.0.1 --port 8080
```

Then open `http://127.0.0.1:8080`, click the bottom-right Chatbot icon, and test:
- **Chat in any language / Voice Mic / `Listen` button**
- **PDF Reports** (while signed in with appropriate role)
- **Event Logo / Banner Designer** (while signed in as `Super Admin`, `College President`, or `Teacher`)
