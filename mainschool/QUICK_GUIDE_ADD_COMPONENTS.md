# Quick Guide: Where to Add Subject Components

## 🎯 EXACT LOCATION

### Step 1: Navigate to Subjects Page
```
Dashboard → Click "Subjects" in the sidebar menu
(Look for the icon with "subject" label)
```

### Step 2: Click "Add Subject" Button
```
┌─────────────────────────────────────────────────────────┐
│  Subjects Management                    [+ Add Subject] │ ← CLICK HERE!
├─────────────────────────────────────────────────────────┤
│                                                          │
│  Tabs: [Subjects] [Grade Subjects] [Teacher Assignments]│
│                                                          │
│  Subject List appears here...                           │
└─────────────────────────────────────────────────────────┘
```

### Step 3: Fill the Modal Form

When you click "Add Subject", a popup (modal) appears:

```
┌──────────────────────────────────────────────┐
│  Add New Subject                          ✕  │
├──────────────────────────────────────────────┤
│                                              │
│  Subject Name *                              │
│  [_____________________________]             │
│                                              │
│  Subject Code *                              │
│  [_____________________________]             │
│                                              │
│  Parent Subject (Optional)                   │
│  [None - This is a main subject ▼]          │ ← SELECT PARENT HERE!
│  ↑                                           │
│  └─ This dropdown shows all main subjects    │
│                                              │
│  Display Order                               │
│  [0]                                         │ ← Shows when parent selected
│                                              │
│  Description                                 │
│  [_____________________________]             │
│  [_____________________________]             │
│                                              │
│  ☑ Core Subject (mandatory for all students)│
│                                              │
│  ☑ Show separately in report cards           │ ← Shows when parent selected
│                                              │
│  [Cancel]              [Add Subject]         │
└──────────────────────────────────────────────┘
```

---

## 📋 WHAT TO FILL

### For MAIN Subject (Parent):
```
Subject Name: English
Subject Code: ENG
Parent Subject: None - This is a main subject
Description: English Language
☑ Core Subject
```

### For COMPONENT (Branch):
```
Subject Name: English Composition
Subject Code: ENG-COMP
Parent Subject: English (ENG) ← IMPORTANT!
Display Order: 1
Description: English Composition and Writing
☑ Core Subject
☑ Show separately in report cards
```

---

## 🔍 HOW TO FIND THE PARENT SUBJECT DROPDOWN

The **"Parent Subject"** dropdown appears in the **Add Subject** modal.

**It will show:**
- "None - This is a main subject" (default)
- All existing main subjects (e.g., "English (ENG)", "Mathematics (MATH)")

**When you select a parent:**
- "Display Order" field appears
- "Show separately in report cards" checkbox appears

---

## ✅ RESULT

After adding components, your subjects list will look like:

```
English                    ENG      Core    3 components
  → English Composition    ENG-COMP Core    -
  → English Grammar        ENG-GRAM Core    -
  → English Literature     ENG-LIT  Core    -
```

---

## 🚀 QUICK STEPS

1. **Go to:** Dashboard → Subjects
2. **Click:** "Add Subject" button (top right)
3. **First time:** Create main subject (leave Parent as "None")
4. **Second time:** Create component (select Parent from dropdown)
5. **Repeat:** Add more components as needed

---

## 💡 TIP

You can add components at any time! Just:
1. Make sure the parent subject exists first
2. Click "Add Subject"
3. Select the parent from the dropdown
4. Fill in component details
5. Done!

The parent subject dropdown will automatically show all available main subjects.
