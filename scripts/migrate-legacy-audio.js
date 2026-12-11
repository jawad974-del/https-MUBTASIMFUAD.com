"use strict";

const fs = require("node:fs");
const path = require("node:path");
const Database = require("better-sqlite3");

const baseUrl = process.env.MIGRATION_URL || "http://127.0.0.1:8000";
const legacyDataDirectory = path.resolve(process.env.LEGACY_DATA_DIR || path.join(__dirname, "..", "data"));
const username = process.env.OWNER_USERNAME || "mubtasim";
const password = process.env.OWNER_PASSWORD;

if (process.env.RUN_LEGACY_AUDIO_MIGRATION !== "1") {
  console.error("Set RUN_LEGACY_AUDIO_MIGRATION=1 after reviewing the destination and legacy data directory.");
  process.exit(1);
}
if (!password || password.length < 12) {
  console.error("Set OWNER_PASSWORD to the PHP site's owner password (at least 12 characters).");
  process.exit(1);
}

let destination;
try {
  destination = new URL(baseUrl);
} catch {
  console.error("MIGRATION_URL must be an absolute HTTP or HTTPS URL.");
  process.exit(1);
}
if (!["http:", "https:"].includes(destination.protocol) || destination.username || destination.password) {
  console.error("MIGRATION_URL must use HTTP(S) and must not contain embedded credentials.");
  process.exit(1);
}

const databasePath = path.join(legacyDataDirectory, "voice-introduction.sqlite");
if (!fs.existsSync(databasePath)) {
  console.error(`Legacy database was not found at ${databasePath}.`);
  process.exit(1);
}

const legacy = new Database(databasePath, { readonly: true, fileMustExist: true });
let cookie = "";
let csrfToken = "";

const request = async (route, options = {}) => {
  const headers = new Headers(options.headers || {});
  headers.set("Origin", destination.origin);
  if (cookie) headers.set("Cookie", cookie);
  if (csrfToken && options.method && options.method !== "GET") headers.set("X-CSRF-Token", csrfToken);
  const response = await fetch(new URL(route, destination), { ...options, headers, redirect: "error" });
  const setCookie = response.headers.get("set-cookie");
  if (setCookie) cookie = setCookie.split(";")[0];
  if (!response.ok) {
    const body = await response.text();
    throw new Error(`Destination returned ${response.status}: ${body.slice(0, 300)}`);
  }
  return response;
};

(async () => {
  try {
    const login = await request("/api/admin/login", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ username, password })
    });
    await login.json();
    const csrf = await request("/api/admin/csrf");
    csrfToken = (await csrf.json()).token;

    const records = legacy.prepare("SELECT * FROM voice_audio ORDER BY created_at ASC, rowid ASC").all();
    let imported = 0;
    for (const record of records) {
      if (path.basename(record.storage_name) !== record.storage_name) {
        throw new Error("Legacy database contains an unsafe audio storage path.");
      }
      const filePath = path.join(legacyDataDirectory, "audio", record.storage_name);
      if (!fs.existsSync(filePath)) throw new Error(`A legacy audio file is missing: ${record.original_name}`);
      const bytes = fs.readFileSync(filePath);
      const form = new FormData();
      form.append("audio", new Blob([bytes], { type: record.mime_type }), record.original_name);
      const uploaded = await request("/api/admin/audio", { method: "POST", body: form });
      const result = await uploaded.json();
      if (record.status === "published") {
        await request(`/api/admin/audio/${encodeURIComponent(result.audio.id)}/publish`, { method: "POST" });
      }
      imported += 1;
    }

    await request("/api/admin/logout", { method: "POST" });
    console.log(`Imported ${imported} legacy voice recording(s). No passwords or database credentials were printed.`);
  } catch (error) {
    console.error("Legacy audio import failed:", error.message);
    process.exitCode = 1;
  } finally {
    legacy.close();
  }
})();
