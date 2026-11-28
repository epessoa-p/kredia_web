# Scripts para producción

Ejecútalos **en orden**, sobre la base de producción. Todos son **reejecutables**: si se cortan o
se corren dos veces, no fallan ni duplican datos. Cada uno registra su migración en la tabla
`migrations`, así que un futuro `php artisan migrate` no los repetirá.

| # | Archivo | Qué hace |
|---|---|---|
| 1 | `001_roles_company_id.sql` | Roles por empresa (`roles.company_id`). Los roles creados desde Cargos pasan a ser de su empresa. |
| 2 | `002_plans_subscriptions.sql` | Tablas `plans` y `subscriptions`, 3 planes (Básico, Pro, Empresa). **Las empresas existentes quedan en el plan Empresa, activas y sin vencimiento.** |
| 3 | `003_installment_loans_collections.sql` | Préstamos en cuotas, plan de pagos, garantes, rutas de cobranza, GPS y anulación de pagos, bitácora de auditoría, tope de tasa por empresa y 4 permisos nuevos. |
| 4 | `004_expense_types_form_type_manager.sql` | Tipos de gasto por empresa (Luz, Agua, Alquiler… para todas las empresas), tipo de formulario de cada categoría (reemplaza los ids fijos 1/2/3), marca de cargo gerente (reemplaza el id fijo 1) y precios de los planes. |
| 5 | `005_whatsapp_notifications.sql` | Recordatorios por WhatsApp: configuración cifrada por empresa, registro de envíos y permiso `notifications.manage`. |
| 6 | `006_finance_accounts_expenses.sql` | Finanzas: cuentas con extracto, proveedores y gastos (G-000001). Los gastos de caja anteriores se copian a Gastos. Categorías "Pago a proveedores" y "Pago a personal", permisos nuevos y módulo de plan `finance` en Pro y Empresa. |
| 7 | `007_my_company_remove_capital.sql` | Menú **Mi empresa** (permiso `my-company.edit` para quien administra usuarios). **Elimina el módulo Capital**: sus aportes y retiros pasan a una cuenta "CAPITAL" en Finanzas › Cuentas y se borra la tabla `company_capital_entries`. |
| 8 | `008_print_documents.sql` | **Impresiones únicas y configurables**: tabla `print_settings` (textos y opciones de cada empresa), texto propio por préstamo (`loan_contracts.body`). Las empresas que ya imprimían conservan su contrato (Santa Cruz, BOLIVIANOS, color verde). **Elimina `document_templates`** dejando el respaldo `document_templates_backup`. |

## Pasos del despliegue

1. **Respaldo** de la base: `mysqldump --routines --triggers <base> > respaldo.sql`
2. Subir el código.
3. Ejecutar los scripts en orden: `mysql <base> < 001_roles_company_id.sql` (y luego 002 … 008).
4. `php artisan optimize:clear`
5. **Mover los documentos de clientes al almacenamiento privado** (una sola vez; se puede repetir):
   `php artisan clients:move-documents-private --dry-run` → revisar → sin `--dry-run`.
6. Verificar que el cron del servidor ejecuta `php artisan schedule:run` cada minuto
   (mora diaria 01:00, aviso a cobradores 07:00 y recordatorios de WhatsApp a clientes 09:00).
7. En el panel del superadmin → **Empresas → Suscripción**: ajustar plan, fechas y límites de cada empresa.

> El script 003 crea procedimientos temporales (`kredia_add_column`, etc.) y los borra al final.
> El usuario de MySQL necesita permiso `CREATE ROUTINE` para ejecutarlo.

> El script 006 usa `ROW_NUMBER()` para numerar los gastos anteriores: necesita MariaDB 10.2+ o MySQL 8+.

> Todos los scripts empiezan con `SET NAMES utf8mb4;` para que los acentos (Teléfono, Préstamo…) se guarden bien.
> Si ya ejecutaste alguno antes de este cambio y ves letras raras (por ejemplo "TELÃ‰FONO") en categorías de gasto o permisos,
> **no lo vuelvas a ejecutar** (crearía duplicados con el nombre correcto): avisa y se corrige con un script puntual.
