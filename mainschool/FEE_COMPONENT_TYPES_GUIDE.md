# Fee Component Types Management Guide

## Overview

You can now manage the TYPES of fee components (like Tuition, Transport, Uniform, Lab Fee, etc.) that appear in your fee structures.

## Setup

### Step 1: Create the Component Types Table
Run this script once:
```
http://localhost/Humanresourse/sms/setup_fee_component_types.php
```

This will:
- Create the `fee_component_types` table
- Add 8 default component types (Tuition, Boarding, Transport, Lunch, Activity, Exam, Library, Other)

### Step 2: Access the Management Page
Go to:
```
Finance → Fee Components tab → Click "Manage Component Types" button
```

Or directly:
```
http://localhost/Humanresourse/sms/manage_fee_components.php
```

## Features

### Add New Component Type
1. Enter component name (e.g., "Uniform Fee", "Lab Fee", "Computer Fee")
2. Add description (optional but recommended)
3. Set display order (determines position in forms)
4. Mark as required if it must be filled
5. Click "Add Component Type"

### Edit Component Type
1. Find the component in the list
2. Click the orange Edit button
3. Modify the details
4. Save changes

### Delete Component Type
1. Find the component in the list
2. Click the red Delete button
3. Confirm deletion
4. Note: Cannot delete if being used in fee structures

### Toggle Active/Inactive
1. Click the eye icon to activate/deactivate
2. Inactive components won't appear in forms
3. Existing structures using them remain unchanged

## Component Properties

### Component Name
- Appears on forms and reports
- Examples: "Tuition Fee", "Transport Fee", "Uniform Fee"

### Component Key
- Auto-generated from name
- Used internally in database
- Example: "uniform_fee" from "Uniform Fee"

### Description
- Helps users understand what the fee covers
- Appears as tooltip or help text

### Display Order
- Controls position in forms (1 = first, 2 = second, etc.)
- Lower numbers appear first

### Required
- If checked, must be filled when creating fee structures
- Tuition is typically required

### Active/Inactive
- Active: Appears in forms
- Inactive: Hidden but data preserved

## Default Components

The system comes with 8 default components:

1. **Tuition Fee** (Required) - Main academic instruction fees
2. **Boarding Fee** - Accommodation and meals for boarding students
3. **Transport Fee** - School bus and transportation services
4. **Lunch Fee** - Midday meal for day scholars
5. **Activity Fee** - Co-curricular activities and sports
6. **Exam Fee** - Examination and assessment costs
7. **Library Fee** - Library resources and services
8. **Other Fees** - Miscellaneous fees

## Adding Custom Components

### Example 1: Uniform Fee
- Component Name: Uniform Fee
- Description: School uniform and PE kit
- Display Order: 9
- Required: No

### Example 2: Lab Fee
- Component Name: Laboratory Fee
- Description: Science lab equipment and materials
- Display Order: 10
- Required: No

### Example 3: Computer Fee
- Component Name: Computer Fee
- Description: ICT lab access and computer resources
- Display Order: 11
- Required: No

## How It Works

1. **Define Component Types** (manage_fee_components.php)
   - Add/edit/delete the types of fees you charge
   - Set their properties and order

2. **Create Fee Structures** (finance.php → Fee Components tab)
   - Select grade and student type
   - Enter amounts for each active component
   - Save the structure

3. **Components Appear in Forms**
   - Only active components show in fee structure forms
   - They appear in the order you specified
   - Required components must be filled

## Benefits

✅ **Flexibility** - Add any fee type your school charges
✅ **Organization** - Control the order components appear
✅ **Clarity** - Add descriptions to explain each fee
✅ **Validation** - Mark critical fees as required
✅ **Control** - Activate/deactivate without deleting data

## Future Enhancements

The system is designed to support:
- Dynamic form generation based on active components
- Component-specific validation rules
- Reporting by component type
- Historical tracking of component changes

## Troubleshooting

### Component not appearing in forms
- Check if it's marked as Active
- Refresh the page

### Cannot delete component
- It's being used in existing fee structures
- Deactivate it instead, or delete the structures first

### Wrong order
- Edit the display_order value
- Lower numbers appear first

## Database Structure

```sql
fee_component_types
- id (Primary Key)
- component_name (Display name)
- component_key (Internal key)
- description (Help text)
- is_required (0 or 1)
- is_active (0 or 1)
- display_order (Integer)
- created_at
- updated_at
```

## Quick Links

- **Setup:** `setup_fee_component_types.php`
- **Manage:** `manage_fee_components.php`
- **Use:** `finance.php?tab=components`
