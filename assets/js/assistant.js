// "Ask Mendly" help assistant widget (markup in includes/assistant-widget.php).
// Keeps the conversation in sessionStorage, sends it to api/assistant.php,
// and renders replies safely: everything is plain text except links written
// as [Service name](service:ID), which become links to that service.

document.addEventListener("DOMContentLoaded", () => {
  const launcher    = document.getElementById("assistantLauncher");
  const panel       = document.getElementById("assistantPanel");
  const closeBtn    = document.getElementById("assistantClose");
  const list        = document.getElementById("assistantMessages");
  const form        = document.getElementById("assistantForm");
  const input       = document.getElementById("assistantInput");
  const suggestions = document.getElementById("assistantSuggestions");
  if (!launcher || !panel) return;

  const STORAGE_KEY = "mendlyAssistant";
  let history = [];   // [{role: "user"|"model", text: "..."}]
  try {
    history = JSON.parse(sessionStorage.getItem(STORAGE_KEY)) || [];
  } catch (e) {
    history = [];
  }

  function save() {
    try {
      sessionStorage.setItem(STORAGE_KEY, JSON.stringify(history.slice(-20)));
    } catch (e) {
      // Without storage the conversation ends with this page
    }
  }

  // Build a message bubble. Text is added with createTextNode, so nothing in
  // a reply is ever treated as HTML.
  function addBubble(role, text) {
    const bubble = document.createElement("div");
    bubble.className = "assistant-msg " + (role === "user" ? "assistant-msg-user" : "assistant-msg-bot");

    const linkPattern = /\[([^\]\n]{1,80})\]\(service:(\d{1,7})\)/g;
    let last = 0;
    let match;
    while ((match = linkPattern.exec(text)) !== null) {
      bubble.appendChild(document.createTextNode(text.slice(last, match.index)));
      const link = document.createElement("a");
      link.href = "pages/service-details.php?id=" + match[2];
      link.textContent = match[1];
      bubble.appendChild(link);
      last = match.index + match[0].length;
    }
    bubble.appendChild(document.createTextNode(text.slice(last)));

    list.appendChild(bubble);
    list.scrollTop = list.scrollHeight;
    return bubble;
  }

  // Restore the conversation from earlier pages
  history.forEach((m) => addBubble(m.role, m.text));
  if (history.length) suggestions.hidden = true;

  // The home page and Browse Services have more buttons for it, in the phone's menu and on
  // the page. Some of them come later, so clicks are caught on the whole page.
  const OPENERS = "#assistantLauncher, [data-open-assistant]";
  let opener = launcher;

  function setOpen(open) {
    panel.hidden = !open;
    document
      .querySelectorAll(OPENERS)
      .forEach((button) => button.setAttribute("aria-expanded", String(open)));
    if (open) return input.focus();
    // A button that is gone, or in a closed menu, can't take the focus
    const others = [document.getElementById("burger-menu"), launcher];
    [opener, ...others].find((button) => {
      button?.focus();
      return document.activeElement === button;
    });
  }
  document.addEventListener("click", (e) => {
    const button = e.target.closest(OPENERS);
    if (!button) return;
    opener = button;
    setOpen(panel.hidden);
  });
  closeBtn.addEventListener("click", () => setOpen(false));
  panel.addEventListener("keydown", (e) => {
    if (e.key === "Escape") setOpen(false);
  });

  const sendBtn = form.querySelector('[type="submit"]');
  let isBusy = false;

  // The field stays as it is meanwhile, so a phone keeps its keyboard
  function setBusy(busy) {
    isBusy = busy;
    sendBtn.setAttribute("aria-disabled", String(busy));
  }

  function ask(question) {
    question = question.trim();
    if (!question || isBusy) return;

    suggestions.hidden = true;
    list.querySelector(".assistant-failed")?.remove();
    // The last one without an answer makes room for this one
    if (history.at(-1)?.role === "user") history.pop();
    history.push({ role: "user", text: question });
    save();
    addBubble("user", question);
    input.value = "";
    answer();
  }

  // Answers the last question. What went wrong is no answer: it isn't kept, and the question can
  // be asked again.
  async function answer() {
    setBusy(true);
    const typing = addBubble("model", "");
    typing.classList.add("assistant-typing");
    typing.setAttribute("aria-label", "Looking for an answer");
    typing.append(...Array.from({ length: 3 }, () => document.createElement("i")));

    let reply;
    let mistake;
    try {
      const res = await fetch("api/assistant.php", {
        method: "POST",
        headers: csrfHeaders({ "Content-Type": "application/json" }),
        body: JSON.stringify({ messages: history.slice(-10) }),
      });
      const data = await res.json().catch(() => ({}));
      reply = data.reply;
      mistake = data.error || "Sorry, something went wrong.";
    } catch (e) {
      mistake = "I couldn’t reach Mendly. Please check your connection.";
    }

    typing.remove();
    setBusy(false);
    if (reply) {
      history.push({ role: "model", text: reply });
      save();
      addBubble("model", reply);
      return;
    }
    const failed = addBubble("model", mistake);
    failed.classList.add("assistant-failed");
    const again = document.createElement("button");
    again.type = "button";
    again.textContent = "Try again";
    again.addEventListener("click", () => {
      failed.remove();
      input.focus();
      answer();
    });
    failed.append(again);
    list.scrollTop = list.scrollHeight;
  }

  form.addEventListener("submit", (e) => {
    e.preventDefault();
    ask(input.value);
  });
  suggestions.querySelectorAll("button").forEach((btn) => {
    btn.addEventListener("click", () => ask(btn.textContent));
  });
});
