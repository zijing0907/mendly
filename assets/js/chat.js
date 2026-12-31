/* ==========================================================================
   CHAT (chat.js)
   The window on every page (includes/chat-widget.php). A message can belong to a repair, so
   that two repairs with the same person can be told apart. Nothing is sent before somebody
   presses "Send", and what couldn't be sent stays in the field.
   ========================================================================== */
let activeId = null;
let conversations = [];

// The expert somebody has chosen with a button on the page, as long as they have no
// conversation yet. The first message starts it.
let newContact = null; // { contact_id, contact_name }

// The repairs that the two have together (api/chat-fetch.php?action=requests)
let repairs = []; // { request_id, item, photo, state }

// What has been written but not sent, for each contact, as long as the page is open:
//   text, files ({ file, previewUrl, key }), requestId (the repair it is about, null for none,
//   undefined as long as nobody has chosen), and the last try ({ content, key })
const drafts = new Map();
let draft = null; // the one of the contact that is shown
let isSending = false;

const launcher = document.getElementById("launcher");
const popup = document.getElementById("popup");
const listItems = document.getElementById("listItems");
const convHeader = document.getElementById("convHeader");
const convMessages = document.getElementById("convMessages");
const composerInput = document.getElementById("composerInput");
const search = document.getElementById("search");
const attachBtn = document.getElementById("attachBtn");
const attachInput = document.getElementById("attachInput");
const stagedAttachments = document.getElementById("stagedAttachments");
const aboutBar = document.getElementById("aboutRequest");
const aboutSelect = aboutBar.querySelector("select");
const aboutPhoto = aboutBar.querySelector("img");
const sendError = document.getElementById("sendError");
const sendBtn = document.getElementById("sendBtn");
const composerEl = document.querySelector("#popup .composer");

const CHECK_SINGLE = '<svg width="14" height="14" viewBox="0 0 16 15" fill="none"><path d="M1 8l4 4L15 2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
const CHECK_DOUBLE = '<svg width="16" height="14" viewBox="0 0 18 14" fill="none"><path d="M1 7l4 4L14 1" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M6 7l4 4L19 1" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';

function initials(name) {
  return name.split(" ").filter(Boolean).slice(0, 2).map(w => w[0]).join("").toUpperCase();
}

// Everything that comes from the database (names, message text) is escaped
// before it goes anywhere near innerHTML, so a message can't inject HTML or
// script into the other person's page.
function escapeHtml(value) {
  return String(value ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;");
}

// MySQL TIMESTAMP columns come back as "YYYY-MM-DD HH:MM:SS" (no timezone
// suffix); swap the space for "T" so the browser parses it as a local time
// instead of guessing.
function toDate(sqlDateTime) {
  return new Date(sqlDateTime.replace(" ", "T"));
}

function formatTime(sqlDateTime) {
  return toDate(sqlDateTime).toLocaleTimeString([], { hour: "numeric", minute: "2-digit" });
}

function dateKey(sqlDateTime) {
  return sqlDateTime.slice(0, 10); // "YYYY-MM-DD"
}

function formatDateSep(sqlDateTime) {
  const d = toDate(sqlDateTime);
  const today = new Date();
  const yesterday = new Date();
  yesterday.setDate(today.getDate() - 1);
  const sameDay = (a, b) => a.toDateString() === b.toDateString();

  if (sameDay(d, today)) return "Today";
  if (sameDay(d, yesterday)) return "Yesterday";
  return d.toLocaleDateString([], { month: "long", day: "numeric", year: "numeric" });
}

// Shows/hides the composer (attach button, textarea, send button). Hidden
// whenever there's no active conversation selected yet.
function setComposerVisible(visible) {
  if (!composerEl) return;
  composerEl.classList.toggle("is-hidden", !visible);
  attachBtn.hidden = Boolean(newContact); // a file needs a conversation to go to
  if (!visible) aboutBar.hidden = true;
}

// Every try to send has a key. The server saves a message with the same key only once.
function newSendKey() {
  return Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, "0")).join("");
}

// Puts what was written to this contact back into the field
function showDraft(contactId) {
  if (!drafts.has(contactId)) drafts.set(contactId, { text: "", files: [], tried: {} });
  draft = drafts.get(contactId);
  if (!draft.text && !draft.files.length) draft.requestId = undefined;
  composerInput.value = draft.text;
  autoResizeComposer();
  renderStagedAttachments();
  showSendError("");
}

function showSendError(text, canRetry = false) {
  sendError.hidden = !text;
  sendError.querySelector("span").textContent = text;
  sendError.querySelector("button").hidden = !canRetry;
}

// Renders a placeholder in the message pane when no conversation is open.
function renderEmptyConversation() {
  convHeader.innerHTML = "";
  convMessages.innerHTML = `<div class="conv-empty">Select a conversation to start chatting</div>`;
  setComposerVisible(false);
}

// Before the first message to an expert
function renderNewConversation() {
  renderConvHeader(newContact);
  convMessages.innerHTML = `<div class="conv-empty">Write to ${escapeHtml(newContact.contact_name)} about your repair</div>`;
  setComposerVisible(true);
}

// ---- Which repair a message is about ----
const repairName = r => `${r.item}, request #${r.request_id}`;

async function loadRepairs(contactId) {
  const res = await fetch(`api/chat-fetch.php?action=requests&contact_id=${contactId}`).catch(() => null);
  return res?.ok ? res.json() : [];
}

// The list above the field: the repair of the button that opened the chat, or else that of
// the last message, until somebody chooses another
function renderAbout(messages = []) {
  if (draft.requestId === undefined) {
    draft.requestId = messages.findLast(m => m.request_id)?.request_id ?? null;
  }
  const chosen = repairs.find(r => r.request_id === draft.requestId);
  aboutBar.hidden = !repairs.length;
  aboutSelect.replaceChildren(
    ...repairs.map(r => new Option(repairName(r), r.request_id, false, r === chosen)),
    new Option("Something else", "", false, !chosen)
  );
  showAboutPhoto();
}

function showAboutPhoto() {
  const chosen = repairs.find(r => r.request_id === draft.requestId);
  aboutPhoto.hidden = !chosen;
  if (chosen) aboutPhoto.src = chosen.photo;
}

aboutSelect.addEventListener("change", () => {
  draft.requestId = Number(aboutSelect.value) || null;
  showAboutPhoto();
});

// Above the first message about another repair: which one it is, and the way to it
function buildRepairLabel(requestId) {
  const repair = repairs.find(r => r.request_id === requestId);
  const label = document.createElement(repair ? "a" : "div");
  label.className = "msg-about";
  if (!repair) {
    label.textContent = requestId ? `Request #${requestId}` : "Something else";
    return label;
  }
  label.href = popup.dataset.role === "expert"
    ? `pages/my-requests-expert.php#request-${requestId}`
    : `pages/my-requests.php?request=${requestId}#request-${requestId}`;
  const photo = document.createElement("img");
  photo.src = repair.photo;
  photo.alt = "";
  const name = document.createElement("span");
  name.textContent = repairName(repair);
  label.append(photo, name);
  return label;
}

async function loadConversations() {
  const asked = newContact;
  const res = await fetch("api/chat-fetch.php?action=list").catch(() => null);
  if (!res?.ok) {
    if (!newContact) renderProblem();
    return;
  }
  conversations = await res.json();
  if (asked !== newContact) return; // somebody else has been chosen in between

  // The chosen expert may have a conversation already
  const known = newContact && conversations.find(c => c.contact_id === newContact.contact_id);
  if (known) {
    known.unread_count = 0;
    activeId = known.conversation_id;
    newContact = null;
  }

  if (newContact) {
    renderList();
    repairs = await loadRepairs(newContact.contact_id);
    if (asked === newContact) renderAbout();
    return;
  }

  if (!conversations.length) {
    activeId = null;
    renderList();
    renderEmptyConversation();
    return;
  }

  if (!activeId) {
    renderList();
    renderEmptyConversation();
    return;
  }

  renderList();
  await loadMessages(activeId);
}

// The list couldn't be loaded
function renderProblem() {
  convHeader.innerHTML = "";
  convMessages.innerHTML = `<div class="conv-empty"><p>We couldn’t load your messages. <button type="button" class="read-more-btn">Try again</button></p></div>`;
  convMessages.querySelector("button").onclick = loadConversations;
  setComposerVisible(false);
}

function renderList() {
  const q = search.value.toLowerCase();
  // The list is built anew each time; remember where the keyboard was in it.
  const focusedId = listItems.contains(document.activeElement)
    ? document.activeElement.dataset.id
    : null;
  listItems.innerHTML = "";
  conversations
    .filter(c => c.contact_name.toLowerCase().includes(q))
    .forEach(c => {
      const isActive = c.conversation_id === activeId;
      const button = document.createElement("button");
      button.type = "button";
      button.dataset.id = c.conversation_id;
      button.className = "contact" + (isActive ? " active" : "");
      if (isActive) button.setAttribute("aria-current", "true");
      button.innerHTML = `
        <span class="avatar" aria-hidden="true">${escapeHtml(initials(c.contact_name))}</span>
        <span class="info">
          <span class="name">${escapeHtml(c.contact_name)}</span>
          <span class="preview">${escapeHtml(c.last_message ?? "Attachment")}</span>
        </span>
        ${c.unread_count > 0 ? '<span class="dot" role="img" aria-label="Unread messages"></span>' : ""}
      `;
      button.onclick = () => {
        activeId = c.conversation_id;
        newContact = null;
        c.unread_count = 0;
        showDraft(c.contact_id);
        renderList();
        setComposerVisible(true);
        loadMessages(activeId);
      };
      listItems.appendChild(button);
      if (String(c.conversation_id) === focusedId) button.focus();
    });
}

function renderConvHeader(convo) {
  convHeader.innerHTML = convo
    ? `<div class="avatar">${escapeHtml(initials(convo.contact_name))}</div>
       <div class="conv-header-name">${escapeHtml(convo.contact_name)}</div>`
    : "";
}

// Keep this in sync with $maxBytes in chat_upload.php.
const MAX_ATTACHMENT_BYTES = 15 * 1024 * 1024; // 15MB

function renderStagedAttachments() {
  stagedAttachments.innerHTML = "";
  const { files } = draft;
  files.forEach((entry, index) => {
    const item = document.createElement("div");
    item.className = "staged-item";

    const isVideo = entry.file.type.startsWith("video/");
    const mediaEl = document.createElement(isVideo ? "video" : "img");
    mediaEl.src = entry.previewUrl;
    if (isVideo) mediaEl.muted = true;

    const removeBtn = document.createElement("button");
    removeBtn.type = "button";
    removeBtn.className = "remove-btn";
    removeBtn.setAttribute("aria-label", "Remove");
    removeBtn.textContent = "×";
    removeBtn.onclick = () => {
      if (isSending) return;
      URL.revokeObjectURL(entry.previewUrl);
      files.splice(index, 1);
      renderStagedAttachments();
    };

    item.appendChild(mediaEl);
    item.appendChild(removeBtn);
    stagedAttachments.appendChild(item);
  });
}

async function uploadPendingFile(entry, conversationId, requestId) {
  const formData = new FormData();
  formData.append("attachment", entry.file);
  formData.append("conversation_id", conversationId);
  formData.append("request_id", requestId ?? "");
  formData.append("send_key", entry.key);
  const res = await fetch("api/chat-upload.php", { method: "POST", headers: csrfHeaders(), body: formData });
  if (!res.ok) {
    const err = await res.json().catch(() => ({}));
    throw new Error(err.error || `Failed to upload ${entry.file.name}`);
  }
}

function buildMessageRow(m) {
  const isMe = m.sender_type === popup.dataset.role; // "customer" or "expert"
  const isAttachment = !!m.attachment_path;

  const row = document.createElement("div");
  row.className = "msg-row " + (isMe ? "me" : "them");

  const bubble = document.createElement("div");
  bubble.className = "msg " + (isMe ? "me" : "them") + (isAttachment ? " attachment" : "");

  if (isAttachment) {
    const isVideo = /\.mp4$/i.test(m.attachment_path);
    const mediaEl = document.createElement(isVideo ? "video" : "img");
    mediaEl.src = m.attachment_path;
    if (isVideo) mediaEl.controls = true;
    else mediaEl.alt = "Attachment";
    bubble.appendChild(mediaEl);
    row.appendChild(bubble);

    // Media messages show their timestamp/status below the bubble rather
    // than inline over the text, per .msg-time (as opposed to .msg-time-inline).
    const timeEl = document.createElement("span");
    timeEl.className = "msg-time";
    const isRead = m.is_read == 1;
    const statusHtml = isMe
      ? `<span class="msg-status ${isRead ? "read" : ""}">${isRead ? CHECK_DOUBLE : CHECK_SINGLE}</span>`
      : "";
    timeEl.innerHTML = `${formatTime(m.sent_at)}${statusHtml}`;
    row.appendChild(timeEl);

    return row;
  }

  const textEl = document.createElement("div");
  textEl.className = "msg-text collapsed";
  textEl.textContent = m.message_text;

  const timeEl = document.createElement("span");
  timeEl.className = "msg-time-inline";
  const isRead = m.is_read == 1;
  const statusHtml = isMe
    ? `<span class="msg-status ${isRead ? "read" : ""}">${isRead ? CHECK_DOUBLE : CHECK_SINGLE}</span>`
    : "";
  timeEl.innerHTML = `${formatTime(m.sent_at)}${statusHtml}`;

  textEl.appendChild(timeEl);
  bubble.appendChild(textEl);
  row.appendChild(bubble);

  // Only show "Read more" if the text is actually clamped by .collapsed's
  // max-height. Measured after paint since collapsed elements need layout.
  requestAnimationFrame(() => {
    if (textEl.scrollHeight > textEl.clientHeight + 2) {
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className = "read-more-btn";
      btn.textContent = "Read more";
      btn.onclick = () => {
        const stillCollapsed = textEl.classList.toggle("collapsed");
        btn.textContent = stillCollapsed ? "Read more" : "Read less";
      };
      row.appendChild(btn);
    } else {
      textEl.classList.remove("collapsed");
    }
  });

  return row;
}

async function loadMessages(conversationId) {
  const convo = conversations.find(c => c.conversation_id === conversationId);
  const [res, theirs] = await Promise.all([
    fetch(`api/chat-fetch.php?action=messages&conversation_id=${conversationId}`).catch(() => null),
    loadRepairs(convo.contact_id)
  ]);
  if (conversationId !== activeId) return; // somebody else has been chosen in between
  if (!res?.ok) {
    renderProblem();
    return;
  }
  const messages = await res.json();
  if (conversationId !== activeId) return;

  repairs = theirs;
  renderConvHeader(convo);
  setComposerVisible(true);
  renderAbout(messages);
  convMessages.innerHTML = "";

  let lastDateKey = null;
  let lastRequest = null;
  messages.forEach(m => {
    const dk = dateKey(m.sent_at);
    if (dk !== lastDateKey) {
      const sep = document.createElement("div");
      sep.className = "date-sep";
      sep.textContent = formatDateSep(m.sent_at);
      convMessages.appendChild(sep);
      lastDateKey = dk;
    }
    if (m.request_id !== lastRequest) {
      convMessages.appendChild(buildRepairLabel(m.request_id));
      lastRequest = m.request_id;
    }
    convMessages.appendChild(buildMessageRow(m));
  });

  convMessages.scrollTop = convMessages.scrollHeight;
}

function autoResizeComposer() {
  const maxHeight = 120;
  composerInput.style.height = "auto";
  const next = Math.min(composerInput.scrollHeight, maxHeight);
  composerInput.style.height = next + "px";
  composerInput.style.overflowY = composerInput.scrollHeight > maxHeight ? "auto" : "hidden";
}

async function sendMessage() {
  const mine = draft;
  const text = composerInput.value.trim();
  if (isSending || !mine || (!text && !mine.files.length)) return;

  // The answer belongs to this contact, even if another one is chosen in between
  const contact = newContact;
  let conversationId = activeId;
  if (!conversationId && !contact) return;

  isSending = true;
  [sendBtn, attachBtn, aboutSelect].forEach(control => (control.disabled = true));
  composerInput.readOnly = true;
  showSendError("");

  try {
    // Attachments go out first, each as its own message, in the order they
    // were staged; the caption (if any) follows as a separate text message.
    while (mine.files.length) {
      const [entry] = mine.files;
      await uploadPendingFile(entry, conversationId, mine.requestId);
      URL.revokeObjectURL(entry.previewUrl);
      mine.files.shift();
      if (draft === mine) renderStagedAttachments();
    }

    if (text) {
      const message = { text, request_id: mine.requestId };
      const content = JSON.stringify(message);
      if (content !== mine.tried.content) mine.tried = { content, key: newSendKey() };

      const res = await fetch("api/chat-send.php", {
        method: "POST",
        headers: csrfHeaders({ "Content-Type": "application/json" }),
        body: JSON.stringify({
          ...message,
          ...(conversationId ? { conversation_id: conversationId } : { target_id: contact.contact_id }),
          send_key: mine.tried.key
        })
      });
      const answer = await res.json().catch(() => ({}));
      if (!res.ok || !answer.conversation_id) {
        throw new Error(answer.error || "");
      }
      if (!conversationId && newContact === contact) {
        activeId = answer.conversation_id;
        newContact = null;
      }
    }

    mine.text = "";
    mine.tried = {};
    if (draft === mine) {
      composerInput.value = "";
      autoResizeComposer();
    }
    await loadConversations();
  } catch (err) {
    // A TypeError is what fetch says when there is no connection
    const reason = err instanceof TypeError ? "" : err.message;
    if (draft === mine) showSendError(`Not sent. ${reason || "Please check your connection."}`, true);
  } finally {
    isSending = false;
    [sendBtn, attachBtn, aboutSelect].forEach(control => (control.disabled = false));
    composerInput.readOnly = false;
  }
}

sendBtn.onclick = sendMessage;
sendError.querySelector("button").onclick = sendMessage;
composerInput.addEventListener("input", () => {
  draft.text = composerInput.value;
  autoResizeComposer();
});
composerInput.addEventListener("keydown", e => {
  if (e.key === "Enter" && !e.shiftKey && !e.isComposing) {
    e.preventDefault();
    sendMessage();
  }
});
search.addEventListener("input", renderList);

if (attachBtn && attachInput) {
  attachBtn.onclick = () => attachInput.click();

  // Stage the picked files for preview — nothing uploads until Send is clicked.
  // Each file is checked against the size limit on its own, so one oversized
  // file doesn't block the rest of the batch — it's just skipped with its
  // own message.
  attachInput.addEventListener("change", () => {
    const rejected = [];

    Array.from(attachInput.files).forEach(file => {
      if (file.size > MAX_ATTACHMENT_BYTES) {
        rejected.push(`${file.name} (${(file.size / (1024 * 1024)).toFixed(1)} MB)`);
        return;
      }
      draft.files.push({ file, previewUrl: URL.createObjectURL(file), key: newSendKey() });
    });

    attachInput.value = ""; // reset so picking the same file(s) again still fires "change"
    renderStagedAttachments();

    showSendError(rejected.length ? `Larger than 15 MB: ${rejected.join(", ")}` : "");
  });
}

let chatOpener = null; // the button on the page, if one has opened the window
function openPopup() {
  popup.classList.add("open");
  launcher.classList.add("hidden");
}
launcher.onclick = () => {
  chatOpener = null;
  openPopup();
  loadConversations();
};
// The keyboard goes back to where it came from
function closePopup() {
  popup.classList.remove("open");
  launcher.classList.remove("hidden");
  (chatOpener ?? launcher).focus({ preventScroll: true });
}
document.getElementById("minimize").onclick = closePopup;
popup.addEventListener("keydown", e => {
  if (e.key === "Escape" && !e.isComposing) closePopup();
});

// Hide the composer immediately on load, before any conversation data
// has come back — avoids a flash of the input box before loadConversations()
// resolves.
setComposerVisible(false);

// "Chat with Sarah" on Service Details and "Message Sarah" on My requests: the same
// window, on the conversation with that expert, about that repair. This sends nothing.
async function openChat({ id, name, requestId }) {
  const contact = { contact_id: Number(id), contact_name: name };
  activeId = null;
  newContact = contact;
  repairs = [];
  showDraft(contact.contact_id);
  if (requestId) draft.requestId = Number(requestId);
  // The button may be in a dialog that has just closed. Then the keyboard is at the one that
  // opened it.
  chatOpener = document.activeElement === document.body ? null : document.activeElement;
  openPopup();
  renderNewConversation();
  aboutBar.hidden = true;
  await loadConversations();
  // With a finger the keyboard would cover the messages at once
  (matchMedia("(pointer: fine)").matches ? composerInput : convMessages).focus();
}

// Caught on the whole page, because My requests gets new cards
document.addEventListener("click", ({ target }) => {
  const button = target.closest("[data-expert-id]");
  if (!button) return;
  const { expertId, expertName, requestId } = button.dataset;
  if (!button.closest("dialog")) button.focus({ preventScroll: true }); // Safari doesn't
  openChat({ id: expertId, name: expertName, requestId });
});

// A page has just sent a message of its own (my-requests.js)
function refreshChat() {
  if (popup.classList.contains("open") && !isSending) loadConversations();
}

// After a login, Service Details opens it by itself (#chat, see includes/auth.php)
const chatWithExpert = document.getElementById("chatWithExpert");
if (chatWithExpert && location.hash === "#chat") {
  history.replaceState(history.state, "", location.pathname + location.search);
  chatWithExpert.click();
}
