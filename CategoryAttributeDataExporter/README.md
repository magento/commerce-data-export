# Overview
Module adds custom (user-defined) EAV attribute support for categories to the Data Exporter.

- add `attributes` field on the categories feed
- add `categoryAttributes` feed - category-attribute metadata feed (attribute code, label, data type, per store/website/store view)

## Admin UI
- **Stores > Attributes > Category** – manage user-defined category attributes (default label and data type: Text Field, Text Area, Yes/No, Date). Attribute code and data type cannot be changed after creation.
- **Catalog > Categories** – user-defined attributes are rendered in the "Custom Attributes" section of the category edit form (supports store view scope and "Use Default Value").

## Attribute deletion
Affected category IDs are captured before their attribute values are deleted. Feed updates are
scheduled only after the deletion transaction commits, including when deletion is part of an outer
transaction. Rolling back deletion does not schedule an update.
