<?php
// The only file you need to edit.

// Which AI watches the matches: 'gemini', or 'local' for a model you run yourself (see models/README.md)
const AI = 'gemini';
const LOCAL_URL = 'http://127.0.0.1:8199/v1/chat/completions';

// Gemini (free key from https://aistudio.google.com/apikey)
const GEMINI_KEY   = '';
const GEMINI_MODEL = 'gemini-3.5-flash';
const GEMINI_URL   = 'https://generativelanguage.googleapis.com/v1beta/models/';

// Database (created automatically on first load)
const DB_HOST = 'localhost';
const DB_NAME = 'clubs_coach';
const DB_USER = 'root';
const DB_PASS = '';

// Email. Leave SMTP_HOST empty to switch email off.
const SMTP_HOST = '';
const SMTP_PORT = 587;
const SMTP_USER = '';
const SMTP_PASS = '';
const MAIL_FROM = '';
const MAIL_NAME = 'Clubs Coach';

// Limits
const DAILY_REVIEWS = 10;   // whole site, protects your free Gemini limit
const MAX_MINUTES   = 40;   // longest video allowed
const SCAN_SECONDS  = 60;   // length of each chunk sent to Gemini
const SCAN_FPS      = 4;    // frames a second Gemini looks at

// Public address of this folder once it is online, e.g. https://example.com/clubs-coach (empty = detect)
const APP_URL = '';

// Opens setup.php on the live site. Make one up, 12 characters or more. Your own computer doesn't need it
const SETUP_KEY = '';

// Leave empty to find ffmpeg automatically, or put the full path here
const FFMPEG = '';
