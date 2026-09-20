import type { SVGProps } from 'react';

/**
 * One custom, hand-built icon family for the entire app — no emoji, no
 * third-party icon font. Every icon shares: 1.75px stroke, round caps/
 * joins, 24x24 viewbox, currentColor fill=none. This is what "one
 * consistent icon family" from the design spec actually means in code:
 * a single component with a name-keyed path map, so every icon is
 * pixel-aligned and visually related to every other icon by construction.
 */
type IconName =
  | 'dashboard' | 'students' | 'teachers' | 'classes' | 'subjects' | 'grades'
  | 'attendance' | 'assignments' | 'communications' | 'reports' | 'settings'
  | 'logout' | 'search' | 'sun' | 'moon' | 'plus' | 'edit' | 'trash' | 'eye'
  | 'download' | 'mail' | 'phone' | 'x' | 'check' | 'users' | 'chart' | 'clock'
  | 'filter' | 'bell' | 'send' | 'award' | 'book' | 'target' | 'camera'
  | 'chevronDown' | 'chevronLeft' | 'chevronRight' | 'menu' | 'shield'
  | 'database' | 'warning' | 'info' | 'grid' | 'list' | 'upload' | 'link'
  | 'calendar' | 'megaphone' | 'inbox' | 'building'
  | 'exam' | 'finance' | 'article' | 'gallery' | 'files' | 'bus' | 'parent'
  | 'star' | 'bookmark' | 'copy' | 'file' | 'folder' | 'image' | 'video'
  | 'wallet' | 'refresh' | 'heart' | 'home' | 'play' | 'pause' | 'save' | 'print'
  | 'tag' | 'external' | 'trophy' | 'dots' | 'minus' | 'mic' | 'volume' | 'volumeOff'
  | 'pin' | 'archive' | 'forward' | 'reply' | 'ban' | 'flag' | 'sticker' | 'gif'
  | 'poll' | 'schedule' | 'saved' | 'mute' | 'chevronsUp' | 'chevronUp' | 'arrowDown' | 'usersAdd' | 'logout2' | 'crown' | 'checks' | 'pencil' | 'paperclip'
  | 'chess' | 'gamepad' | 'swap' | 'timer' | 'flip';

const PATHS: Record<IconName, string> = {
  dashboard: 'M3 13h8V3H3v10Zm0 8h8v-6H3v6Zm10 0h8V11h-8v10Zm0-18v6h8V3h-8Z',
  students: 'M12 3 1 8l11 5 9-4.09V17h2V8L12 3ZM5 13.18v3.64L12 20l7-3.18v-3.64L12 16l-7-2.82Z',
  teachers: 'M12 12a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9ZM4 21v-1.2c0-3.09 3.58-5.8 8-5.8s8 2.71 8 5.8V21',
  classes: 'M3.5 4.5h17v13h-17zM8 20.5h8M12 17.5v3',
  subjects: 'M4.5 19V5a2.5 2.5 0 0 1 2.5-2.5h12.5V19H7A2.5 2.5 0 0 0 4.5 21.5',
  grades: 'm9 11 3 3 8.5-8.5M20.5 12v7a2 2 0 0 1-2 2H5.5a2 2 0 0 1-2-2V5.5a2 2 0 0 1 2-2H15',
  attendance: 'M3.5 4.5h17v16h-17zM16 2.5v4M8 2.5v4M3.5 10.5h17M9 16l2 2 4-4',
  assignments: 'M14 2.5H7A2.5 2.5 0 0 0 4.5 5v14A2.5 2.5 0 0 0 7 21.5h10a2.5 2.5 0 0 0 2.5-2.5V8.5L14 2.5ZM14 2.5v6h6M8.5 13h7M8.5 17h7',
  communications: 'M20.5 15a2 2 0 0 1-2 2H8l-4 4V6a2 2 0 0 1 2-2h12.5a2 2 0 0 1 2 2Z',
  reports: 'M3.5 3.5v17h17M8 17.5V10M12.5 17.5V6M17 17.5v-4',
  settings: 'M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9c.14.36.35.68.62.96',
  logout: 'M9 21H5.5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2H9M16 17l4.5-5L16 7M20.5 12H9',
  search: 'M11 18.5a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15ZM21 21l-4.3-4.3',
  sun: 'M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10ZM12 1.5v2M12 20.5v2M4.2 4.2l1.4 1.4M18.4 18.4l1.4 1.4M1.5 12h2M20.5 12h2M4.2 19.8l1.4-1.4M18.4 5.6l1.4-1.4',
  moon: 'M21 12.8A9 9 0 1 1 11.2 3 7 7 0 0 0 21 12.8Z',
  plus: 'M12 5v14M5 12h14',
  edit: 'M11 4H4.5a2 2 0 0 0-2 2v13.5a2 2 0 0 0 2 2H18a2 2 0 0 0 2-2V13M18.5 2.5a2.1 2.1 0 0 1 3 3L11 16l-4 1 1-4Z',
  trash: 'M3.5 6h17M8.5 6V4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v2m3.5 0-1 14a2 2 0 0 1-2 2h-8a2 2 0 0 1-2-2l-1-14',
  eye: 'M1.5 12S5.5 4.5 12 4.5 22.5 12 22.5 12 18.5 19.5 12 19.5 1.5 12 1.5 12ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
  download: 'M20.5 15v3.5a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2V15M7 10.5l5 5 5-5M12 15.5v-13',
  mail: 'M2.5 5h19v14h-19zM22 6 12 13 2 6',
  phone: 'M21.5 16.42v3a2 2 0 0 1-2.18 2 19.4 19.4 0 0 1-8.46-3.01 19.1 19.1 0 0 1-5.87-5.87A19.4 19.4 0 0 1 1.98 4.08 2 2 0 0 1 3.97 1.9h3a2 2 0 0 1 2 1.72c.12.94.35 1.86.68 2.75a2 2 0 0 1-.45 2.11L8.09 9.59a16 16 0 0 0 6.32 6.32l1.11-1.11a2 2 0 0 1 2.11-.45c.89.33 1.81.56 2.75.68a2 2 0 0 1 1.72 2.03Z',
  x: 'M18 6 6 18M6 6l12 12',
  check: 'M20 6 9 17l-5-5',
  users: 'M17.5 21v-2a4 4 0 0 0-4-4h-6a4 4 0 0 0-4 4v2M10.5 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM23 21v-2a4 4 0 0 0-3-3.87M16.5 3.13a4 4 0 0 1 0 7.75',
  chart: 'M3.5 3.5v17h17M7.5 13v4.5M12 8v9.5M16.5 5v12.5',
  clock: 'M12 21.5a9.5 9.5 0 1 0 0-19 9.5 9.5 0 0 0 0 19ZM12 6.5v6l4 2',
  filter: 'M21.5 3.5h-19l7.5 8.6v6.4l4 2v-8.4l7.5-8.6Z',
  bell: 'M18 8a6 6 0 0 0-12 0c0 6.5-2.5 8.5-2.5 8.5h17S18 14.5 18 8ZM13.7 20.5a2 2 0 0 1-3.4 0',
  send: 'm21.5 2.5-7 19-4-8.5-8.5-4Z',
  award: 'M12 14.5a6 6 0 1 0 0-12 6 6 0 0 0 0 12ZM15.4 19.5 17 22l-5-3-5 3 1.6-4.5',
  book: 'M4.5 19.5A2.5 2.5 0 0 1 7 17h13.5V4a1 1 0 0 0-1-1H7a2.5 2.5 0 0 0-2.5 2.5Z',
  target: 'M12 21.5a9.5 9.5 0 1 0 0-19 9.5 9.5 0 0 0 0 19ZM12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10ZM12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z',
  camera: 'M22.5 18.5a2 2 0 0 1-2 2h-17a2 2 0 0 1-2-2v-10a2 2 0 0 1 2-2h3.5l2-3h6l2 3h3.5a2 2 0 0 1 2 2ZM12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z',
  chevronDown: 'm6 9 6 6 6-6',
  chevronUp: 'm6 15 6-6 6 6',
  chevronLeft: 'm15 18-6-6 6-6',
  chevronRight: 'm9 18 6-6-6-6',
  menu: 'M3.5 6.5h17M3.5 12h17M3.5 17.5h17',
  shield: 'M12 2.5 4 5.5v6c0 5 3.4 8.9 8 10 4.6-1.1 8-5 8-10v-6Z',
  database: 'M12 5.5c4.7 0 8.5-1.1 8.5-2.5S16.7.5 12 .5 3.5 1.6 3.5 3 7.3 5.5 12 5.5ZM3.5 3v7.5c0 1.4 3.8 2.5 8.5 2.5s8.5-1.1 8.5-2.5V3M3.5 10.5V18c0 1.4 3.8 2.5 8.5 2.5s8.5-1.1 8.5-2.5v-7.5',
  warning: 'M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z',
  info: 'M12 21.5a9.5 9.5 0 1 0 0-19 9.5 9.5 0 0 0 0 19ZM12 11v6M12 7.5h.01',
  grid: 'M3.5 3.5h7.5v7.5h-7.5zM13 3.5h7.5v7.5H13zM3.5 13h7.5v7.5h-7.5zM13 13h7.5v7.5H13z',
  list: 'M8.5 6h12M8.5 12h12M8.5 18h12M3.5 6h.01M3.5 12h.01M3.5 18h.01',
  upload: 'M20.5 15v3.5a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2V15M17 8.5l-5-5-5 5M12 3.5v13',
  link: 'M9.5 14.5 14.5 9.5M11 5.5 12.6 3.9a4 4 0 0 1 5.6 5.6L16.5 11M13 18.5 11.4 20.1a4 4 0 0 1-5.6-5.6L7.5 13',
  calendar: 'M3.5 4.5h17v16h-17zM16 2.5v4M8 2.5v4M3.5 10.5h17M8 14.5h.01M12 14.5h.01M16 14.5h.01',
  megaphone: 'M3 10v4h3.5L15.5 19.5V4.5L6.5 9H3Z M5 14v3.5a1.5 1.5 0 0 0 3 0V14 M18.5 8.5a5 5 0 0 1 0 7',
  inbox: 'M3.5 12h5l1.5 3h4l1.5-3h5M3.5 12 5 4.5h14L20.5 12M3.5 12v6.5a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2V12',
  building: 'M4.5 21.5v-17a1 1 0 0 1 1-1h13a1 1 0 0 1 1 1v17M4.5 21.5h15M8.5 7h1M8.5 11h1M8.5 15h1M14.5 7h1M14.5 11h1M14.5 15h1M10.5 21.5V18a1.5 1.5 0 0 1 1.5-1.5 1.5 1.5 0 0 1 1.5 1.5v3.5',
  exam: 'M7.5 3.5h9a2 2 0 0 1 2 2v15l-6.5-3-6.5 3v-15a2 2 0 0 1 2-2ZM9.5 8.5h5M9.5 12h5',
  finance: 'M2.5 6.5h19v11h-19zM6.5 10.5h3M14.5 10.5h3M12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
  article: 'M5 3.5h11l3.5 3.5v13.5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-16a1 1 0 0 1 1-1ZM16 3.5v3.5h3.5M8 11h8M8 14.5h8M8 8h3',
  gallery: 'M3.5 4.5h17v15h-17zM3.5 16l4.5-4.5 3.5 3.5 4-4 5 5M16 8.5h.01',
  files: 'M3.5 5.5A2 2 0 0 1 5.5 3.5h5l2 2.5h6a2 2 0 0 1 2 2v11a1.5 1.5 0 0 1-1.5 1.5h-14A1.5 1.5 0 0 1 3.5 19Z',
  bus: 'M3.5 7.5A2.5 2.5 0 0 1 6 5h12a2.5 2.5 0 0 1 2.5 2.5V16a2 2 0 0 1-2 2h-1v2h-2.5v-2h-6v2H6.5v-2h-1a2 2 0 0 1-2-2ZM6 13h12M6 13v-3h12v3M7.5 16.5h.01M16.5 16.5h.01',
  parent: 'M12 12a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM4 21v-1.5c0-2.5 2-4.5 4.5-4.5h7c2.5 0 4.5 2 4.5 4.5V21M17.5 5.5a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5ZM17.5 9a5 5 0 0 1 3 1.5',
  star: 'm12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1L3.2 9.4l6.1-.9Z',
  bookmark: 'M5.5 3.5h13v17l-6.5-4-6.5 4Z',
  copy: 'M8.5 8.5h12v12h-12zM4.5 4.5h12v4',
  file: 'M5 3.5h9l5 5v12H5ZM14 3.5v5h5M8 13h8M8 16.5h8',
  folder: 'M3.5 5.5A2 2 0 0 1 5.5 3.5h4l2 2.5h7a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2Z',
  image: 'M3.5 4.5h17v15h-17zM3.5 16l4.5-4.5 3.5 3.5 4-4 5 5M16 8.5h.01',
  video: 'M3.5 5h12a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-12a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM17.5 10l4-2.5v9l-4-2.5',
  wallet: 'M2.5 6.5h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-16a2 2 0 0 1-2-2v-9a2 2 0 0 1 2-2ZM2.5 10h14M13.5 14h3',
  refresh: 'M20.5 12a8.5 8.5 0 1 1-2.5-6M20.5 3.5v5h-5',
  heart: 'M12 20.5S3.5 15.5 3.5 9.8A4.8 4.8 0 0 1 12 7a4.8 4.8 0 0 1 8.5 2.8c0 5.7-8.5 10.7-8.5 10.7Z',
  home: 'm3.5 10.5 8.5-7 8.5 7M5.5 9v11.5h13V9',
  play: 'm8 5 11 7-11 7Z',
  pause: 'M7.5 5h3v14h-3zM13.5 5h3v14h-3z',
  save: 'M5 3.5h11l3.5 3.5v13.5H5ZM8 3.5V9h8V3.5M8 20.5v-6h8v6',
  print: 'M6.5 8.5v-5h11v5M6.5 17h-3v-7h17v7h-3M6.5 14.5h11V21h-11Z',
  tag: 'M3.5 3.5h7L21 14l-7 7L3.5 10.5ZM8 8h.01',
  external: 'M14 3.5h6.5V10M20.5 3.5 10.5 13.5M17.5 14v5.5a1.5 1.5 0 0 1-1.5 1.5H4.5a1.5 1.5 0 0 1-1.5-1.5V8a1.5 1.5 0 0 1 1.5-1.5H10',
  trophy: 'M8 3.5h8v4a4 4 0 0 1-8 0ZM8 5H4.5a1 1 0 0 0-1 1 4.5 4.5 0 0 0 4.5 4.5M16 5h3.5a1 1 0 0 1 1 1 4.5 4.5 0 0 1-4.5 4.5M12 11.5V15M8.5 21h7M9.5 21v-3.5a2.5 2.5 0 0 1 5 0V21',
  dots: 'M5 12h.01M12 12h.01M19 12h.01',
  minus: 'M5 12h14',
  mic: 'M12 16a4 4 0 0 0 4-4V6a4 4 0 0 0-8 0v6a4 4 0 0 0 4 4ZM2.5 12a9.5 9.5 0 0 0 19 0M12 21.5V20',
  volume: 'M11 5 6.5 9H3v6h3.5L11 19ZM15.5 9.5a4.5 4.5 0 0 1 0 5M18.5 6.5a8 8 0 0 1 0 11',
  volumeOff: 'M11 5 6.5 9H3v6h3.5L11 19V5ZM16 9.5l5 5M21 9.5l-5 5',
  pin: 'M12 21.5 5 12.5c-1.6-1.7-2.4-3.8-2.2-5.9.2-2 1.8-3.6 3.8-3.8 2.1-.2 4.2.6 5.9 2.2l-.5-.5 2.5 2.5-.5-.5c1.6 1.7 2.4 3.8 2.2 5.9-.2 2-1.8 3.6-3.8 3.8Z',
  archive: 'M3.5 5.5h17v4h-17zM5.5 9.5v9a2 2 0 0 0 2 2h9a2 2 0 0 0 2-2v-9M10 13.5h4',
  forward: 'M4 19.5v-3a5 5 0 0 1 5-5h10M15 5.5l4.5 4.5L15 14.5M19.5 10H9',
  reply: 'M20.5 14.5a8 8 0 0 0-8-8h-9M8 3.5 3.5 8 8 12.5',
  ban: 'M12 21.5a9.5 9.5 0 1 0 0-19 9.5 9.5 0 0 0 0 19ZM5.5 5.5l13 13',
  flag: 'M4.5 21.5v-17M4.5 5.5h14l-2.5 4 2.5 4h-14',
  sticker: 'M20.5 12.5A8.5 8.5 0 0 1 12 21H5.5a1 1 0 0 1-1-1V13a8.5 8.5 0 1 1 16-.5ZM12 3.5a8.5 8.5 0 0 1 8.5 8.5c-4 0-4.5.5-4.5 4.5a8.5 8.5 0 0 1-4-13Z',
  gif: 'M3.5 5.5h17v13h-17zM8 9.5v5M8 12h3M14 9.5v5M14 12h2.5M14 14.5h2',
  poll: 'M3.5 3.5h17v17h-17zM8.5 10v7M12.5 7v10M16.5 12v5',
  schedule: 'M3.5 4.5h17v16h-17zM16 2.5v4M8 2.5v4M3.5 10.5h17M12 13.5v4l2.5 1.5',
  saved: 'M5.5 3.5h13v17l-6.5-4-6.5 4Z M8.5 8.5h7',
  mute: 'M11 5 6.5 9H3v6h3.5L11 19V5ZM16 9.5l5 5M21 9.5l-5 5',
  chevronsUp: 'm7 15 5-5 5 5M7 19.5l5-5 5 5',
  arrowDown: 'M12 3.5v15M6 13l6 6 6-6',
  usersAdd: 'M14 19v-1.5a3.5 3.5 0 0 0-3.5-3.5h-6A3.5 3.5 0 0 0 1 17.5V19M7.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM18 4.5v6M15 7.5h6',
  logout2: 'M9 21H5.5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2H9M16 17l4.5-5L16 7M20.5 12H9',
  crown: 'm3 6.5 4.5 3.5L12 5l4.5 5L21 6.5V18H3ZM4.5 18.5h15',
  checks: 'm2 13 4.5 4.5L14.5 9M9.5 13 14 17.5 22 9',
  pencil: 'M12 20.5h8.5M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z',
  paperclip: 'm21.4 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48',
  chess: 'M8.5 4a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7ZM8.5 2V1M8.5 4V2M8.5 11v2M8.5 13h-3l-1 7h8l-1-7h-3ZM7 20l-.5 2.5h4L10 20M12 4.5 11 7h2l-1-2.5ZM8.5 11l-1.5 2h3L8.5 11Z',
  gamepad: 'M9 10h2M10 9v2M6.5 11.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM17.5 11.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM6 5h12a5 5 0 0 1 5 5v5a4 4 0 0 1-6.9 2.8L14 15h-4l-2.1 2.8A4 4 0 0 1 1 15v-5a5 5 0 0 1 5-5Z',
  swap: 'M4 9h13M13 5.5 16.5 9 13 12.5M20 15H7M11 11.5 7.5 15 11 18.5',
  timer: 'M12 22a8.5 8.5 0 1 0 0-17 8.5 8.5 0 0 0 0 17ZM12 7.5V12l3 2M10 2.5h4',
  flip: 'm9 7 3-3 3 3M12 4v16M12 20l-3-3M12 20l3-3',
};

interface IconProps extends SVGProps<SVGSVGElement> {
  name: IconName;
  size?: number;
}

export function Icon({ name, size = 20, ...rest }: IconProps) {
  return (
    <svg
      width={size} height={size} viewBox="0 0 24 24" fill="none"
      stroke="currentColor" strokeWidth={1.75} strokeLinecap="round" strokeLinejoin="round"
      aria-hidden="true" focusable="false"
      {...rest}
    >
      <path d={PATHS[name]} />
    </svg>
  );
}

export type { IconName };
