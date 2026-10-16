# Projektregeln
## PHP 8.1+ Enums/ für ITIL-Zustände nutzen
In einem ITSM-System wimmelt es von festen Zuständen (Status, Priorität, Ticket-Typ, Rolle). Verstreue niemals Strings wie 'pending_customer' quer über den Code (Tippfehler-Gefahr!).
Nutze native PHP Backed Enums:

namespace App\Enums;

enum TicketStatus: string {
    case NEW = 'new';
    case ASSIGNED = 'assigned';
    case IN_PROGRESS = 'in_progress';
    case PENDING_CUSTOMER = 'pending_customer';
    case PENDING_VENDOR = 'pending_vendor';
    case RESOLVED = 'resolved';
    case CLOSED = 'closed';

    public function pausesSla(): bool {
        return match($this) {
            self::PENDING_CUSTOMER, self::PENDING_VENDOR => true,
            default => false,
        };
    }
}

## Trennung von klassischen Controllern und Controllers/Api/
Normale Controller (TicketController) geben komplettes HTML über views/ zurück.

API-Controller (Controllers/Api/CollisionController) geben ausschließlich application/json zurück. Das hält die Methoden kurz und übersichtlich.

##Models vs. Repositories vs. Services nicht vermischen
Gerade wenn das Projekt wächst, hilft dir diese strikte Dreiteilung:

Model (Ticket.php): Weiß nur, welche Eigenschaften ein Ticket hat (ID, Titel, Status-Enum, Erstelldatum). Kein SQL, keine Geschäftslogik.

Repository (TicketRepository.php): Weiß nur, wie man ein Ticket per SQL lädt oder speichert (findById(), save()). Keine Berechnung von SLAs oder Prüfungen, ob ein Statuswechsel erlaubt ist.

Service (TicketService.php / SlaCalculatorService.php): Hier sitzt das Gehirn. Der Service prüft über die TicketStateMachine, ob der Wechsel erlaubt ist, berechnet die SLA-Zeiten, ruft das TicketRepository zum Speichern auf und feuert danach das Event über den EventDispatcher.
