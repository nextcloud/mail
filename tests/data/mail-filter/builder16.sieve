### Nextcloud Mail: Filters ### DON'T EDIT ###
require ["fileinto"];
### Nextcloud Mail: Filters ### DON'T EDIT ###
# Hello, this is a test
### Nextcloud Mail: Filters ### DON'T EDIT ###
# FILTER: [{"name":"Negated conditions","enable":true,"operator":"allof","tests":[{"operator":"not_is","values":["alice@example.org","bob@example.org"],"field":"from"},{"operator":"not_contains","values":["newsletter"],"field":"subject"},{"operator":"not_matches","values":["*@example.com"],"field":"to"},{"operator":"contains","values":["invoice"],"field":"subject"}],"actions":[{"type":"fileinto","mailbox":"Invoices"}],"priority":10},{"name":"Single negated condition","enable":true,"operator":"anyof","tests":[{"operator":"not_contains","values":["newsletter"],"field":"subject"}],"actions":[{"type":"stop"}],"priority":20}]
# Negated conditions
if allof (not address :is :all "From" ["alice@example.org", "bob@example.org"], not header :contains "Subject" ["newsletter"], not address :matches :all "To" ["*@example.com"], header :contains "Subject" ["invoice"]) {
	fileinto "Invoices";
}
# Single negated condition
if not header :contains "Subject" ["newsletter"] {
	stop;
}
### Nextcloud Mail: Filters ### DON'T EDIT ###
