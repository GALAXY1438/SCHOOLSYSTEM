# How to Add Subject Components (Branches)

## Where to Add Subject Components

### Location: Subjects Management Page
**Navigation:** Dashboard → Subjects (in sidebar menu)

---

## Step-by-Step Guide

### STEP 1: Create the Main/Parent Subject First

1. Go to **Subjects** page
2. Click the **"Add Subject"** button (top right)
3. Fill in the form:
   ```
   Subject Name: English
   Subject Code: ENG
   Parent Subject: None - This is a main subject (leave as default)
   Description: English Language
   ☑ Core Subject (mandatory for all students)
   ```
4. Click **"Add Subject"**

✅ Your main subject "English" is now created!

---

### STEP 2: Add Components/Branches to the Subject

Now add the components (branches) of English:

#### Component 1: English Composition

1. Click **"Add Subject"** button again
2. Fill in the form:
   ```
   Subject Name: English Composition
   Subject Code: ENG-COMP
   Parent Subject: English (ENG) ← SELECT THIS!
   Display Order: 1
   Description: English Composition and Writing
   ☑ Core Subject (mandatory for all students)
   ☑ Show separately in report cards and exam cards
   ```
3. Click **"Add Subject"**

#### Component 2: English Grammar

1. Click **"Add Subject"** button again
2. Fill in the form:
   ```
   Subject Name: English Grammar
   Subject Code: ENG-GRAM
   Parent Subject: English (ENG) ← SELECT THIS!
   Display Order: 2
   Description: English Grammar and Usage
   ☑ Core Subject (mandatory for all students)
   ☑ Show separately in report cards and exam cards
   ```
3. Click **"Add Subject"**

#### Component 3: English Literature

1. Click **"Add Subject"** button again
2. Fill in the form:
   ```
   Subject Name: English Literature
   Subject Code: ENG-LIT
   Parent Subject: English (ENG) ← SELECT THIS!
   Display Order: 3
   Description: English Literature and Reading
   ☑ Core Subject (mandatory for all students)
   ☑ Show separately in report cards and exam cards
   ```
3. Click **"Add Subject"**

---

## What You'll See After Adding Components

In the Subjects table, you'll see:

```
┌─────────────────────────────────────────────────────────────┐
│ Subject Name              │ Code    │ Type │ Components │   │
├─────────────────────────────────────────────────────────────┤
│ English                   │ ENG     │ Core │    3       │ ✏️ │
│   → English Composition   │ ENG-COMP│ Core │    -       │ ✏️ │
│     Component of: English │         │      │            │   │
│   → English Grammar       │ ENG-GRAM│ Core │    -       │ ✏️ │
│     Component of: English │         │      │            │   │
│   → English Literature    │ ENG-LIT │ Core │    -       │ ✏️ │
│     Component of: English │         │      │            │   │
└─────────────────────────────────────────────────────────────┘
```

**Visual Indicators:**
- Parent subject shows **component count** (3)
- Component subjects are **indented** with arrow (→)
- Component subjects show **"Component of: [Parent Name]"**
- Component subjects have **light gray background**

---

## Common Examples

### Example 1: Mathematics Components
```
Main Subject: Mathematics (MATH)
├── Mathematics Paper 1 (MATH-P1)
├── Mathematics Paper 2 (MATH-P2)
└── Mathematics Paper 3 (MATH-P3)
```

### Example 2: Science Components
```
Main Subject: Science (SCI)
├── Biology (SCI-BIO)
├── Chemistry (SCI-CHEM)
└── Physics (SCI-PHY)
```

### Example 3: Kiswahili Components
```
Main Subject: Kiswahili (KIS)
├── Kiswahili Lugha (KIS-LUGHA)
└── Kiswahili Fasihi (KIS-FASIHI)
```

---

## Important Notes

### ✅ DO:
- Create the parent subject FIRST
- Use consistent naming (e.g., ENG-COMP, ENG-GRAM)
- Set display order (1, 2, 3...) for proper sequencing
- Mark all as CORE if they're mandatory
- Check "Show separately in report cards" if you want individual grades

### ❌ DON'T:
- Don't create components before the parent
- Don't use the same subject code twice
- Don't forget to select the parent subject
- Don't leave display order blank (use 0, 1, 2, 3...)

---

## Editing Components

To edit a component:
1. Click the **Edit (✏️)** button next to the component
2. Modify any field (name, code, parent, order, etc.)
3. Click **"Update Subject"**

---

## Deleting Components

To delete a component:
1. Click the **Delete (🗑️)** button next to the component
2. Confirm deletion

**Warning:** Deleting a parent subject will delete ALL its components!

---

## Using Components in Exams

When creating exams, you can:
1. **Select individual components** for grading
2. **Select the parent** to grade all components together
3. **Mix both** - show parent total + component breakdown

Components will appear in:
- Exam cards
- Report cards
- Grade sheets
- Student transcripts

---

## Quick Access

**To add components:**
1. Dashboard → **Subjects** (sidebar)
2. Click **"Add Subject"** button
3. Select **Parent Subject** dropdown
4. Choose the main subject
5. Fill in component details
6. Click **"Add Subject"**

That's it! Your subject components are now ready to use in exams and reports.
