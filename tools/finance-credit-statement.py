"""Concilia compras, cambios de corte y devoluciones con una autorización limitada al lote."""

import argparse
import base64
import binascii
import ftplib
import hashlib
import http.client
import io
import json
import os
import re
import secrets
import socket
import ssl
import sys
import time
import xml.etree.ElementTree as ET
from datetime import date
from pathlib import Path


SITE = "finanzas.xaanal.com"
MANIFEST = "/finanzas.xaanal.com/storage/app/private/finance-credit-statement-approval.json"
LIMIT = 256 * 1024
CENT_LIMIT = 99_999_999_999_999
BATCH_FIELDS = {"account", "due_date", "expected_balance_cents", "charges"}
CHARGE_FIELDS = {"date", "time", "merchant", "name", "category", "amount_cents", "processing"}
REFUND_FIELDS = {"reference", "date", "amount_cents", "description", "notes"}
PURCHASE_FIELDS = {"date", "time", "merchant", "amount_cents"}
NEXT_FIELDS = {"due_date", "expected_balance_cents", "charges", "moves"}
MOVE_FIELDS = {"id", "date", "name", "amount_cents"}


class OperationError(Exception):
    pass


def unique_keys(pairs):
    obj = {}
    for key, value in pairs:
        if key in obj:
            raise OperationError("Hay una propiedad duplicada en el JSON.")
        obj[key] = value
    return obj


def reject_constant(_value):
    raise OperationError("El JSON contiene un número no válido.")


def read_json(data):
    try:
        return json.loads(data.decode("utf-8-sig"), object_pairs_hook=unique_keys,
                          parse_constant=reject_constant)
    except (ValueError, RecursionError) as exc:
        raise OperationError("Se requiere un documento JSON UTF-8 válido.") from exc


def valid_date(value):
    if not isinstance(value, str):
        return False
    try:
        return date.fromisoformat(value).isoformat() == value
    except ValueError:
        return False


def valid_text(value, maximum=255):
    return isinstance(value, str) and bool(value.strip()) and len(value) <= maximum


def valid_time(value):
    return isinstance(value, str) and re.fullmatch(r"(?:[01][0-9]|2[0-3]):[0-5][0-9]", value) is not None


def valid_cents(value, minimum):
    return type(value) is int and minimum <= value <= CENT_LIMIT


def read_batch(stream):
    raw = stream.read(LIMIT + 1)
    if len(raw) > LIMIT:
        raise OperationError("El lote supera 256 KiB.")
    batch = read_json(raw)
    if (not isinstance(batch, dict)
            or batch.keys() not in (BATCH_FIELDS, BATCH_FIELDS | {"refunds"}, BATCH_FIELDS | {"next_cycle"})):
        raise OperationError("Revisa los campos del lote en el manual de Finanzas.")
    if not valid_text(batch["account"]) or not valid_date(batch["due_date"]):
        raise OperationError("La cuenta o la fecha de vencimiento es inválida.")
    if not valid_cents(batch["expected_balance_cents"], 0):
        raise OperationError("El saldo esperado debe expresarse en centavos enteros.")
    refunds = batch.get("refunds", [])
    if not isinstance(batch["charges"], list) or not isinstance(refunds, list):
        raise OperationError("Las compras y devoluciones deben ser listas.")
    validate_charges(batch)
    count = len(batch["charges"]) + len(refunds)
    if "next_cycle" in batch:
        following = batch["next_cycle"]
        if (not isinstance(following, dict) or following.keys() != NEXT_FIELDS
                or not valid_date(following["due_date"]) or not valid_cents(following["expected_balance_cents"], 0)
                or not isinstance(following["charges"], list) or not isinstance(following["moves"], list)
                or not following["moves"]):
            raise OperationError("Revisa los datos del siguiente corte.")
        source = date.fromisoformat(batch["due_date"])
        target = date.fromisoformat(following["due_date"])
        if (target.year - source.year) * 12 + target.month - source.month != 1:
            raise OperationError("Los vencimientos deben ser de meses consecutivos.")
        count += len(following["charges"]) + len(following["moves"])
        ids = set()
        for move in following["moves"]:
            if (not isinstance(move, dict) or move.keys() != MOVE_FIELDS or type(move["id"]) is not int
                    or move["id"] < 1 or move["id"] in ids or not valid_text(move["name"])
                    or not valid_date(move["date"]) or move["date"] > batch["due_date"]
                    or not valid_cents(move["amount_cents"], 1)):
                raise OperationError("Revisa los folios, fechas, conceptos e importes a trasladar.")
            ids.add(move["id"])
        validate_charges(following)
    if not 1 <= count <= 200:
        raise OperationError("El lote debe contener entre 1 y 200 operaciones.")
    references = set()
    for index, refund in enumerate(refunds, 1):
        if not isinstance(refund, dict) or refund.keys() not in (REFUND_FIELDS, REFUND_FIELDS | {"purchase"}):
            raise OperationError(f"Faltan o sobran campos en la devolución {index}.")
        reference = refund["reference"]
        if (not valid_text(reference, 200) or reference != reference.strip() or reference in references
                or not valid_date(refund["date"]) or not valid_cents(refund["amount_cents"], 1)
                or not valid_text(refund["description"]) or not valid_text(refund["notes"], 5000)):
            raise OperationError(f"Revisa la referencia, fecha, importe y evidencia de la devolución {index}.")
        references.add(reference)
        if "purchase" in refund:
            source = refund["purchase"]
            if (not isinstance(source, dict) or source.keys() != PURCHASE_FIELDS or not valid_date(source["date"])
                    or source["date"] > refund["date"] or not valid_time(source["time"]) or not valid_text(source["merchant"])
                    or not valid_cents(source["amount_cents"], refund["amount_cents"])):
                raise OperationError(f"Revisa la compra de origen de la devolución {index}.")
    try:
        body = json.dumps(batch, ensure_ascii=False, sort_keys=True, separators=(",", ":")).encode("utf-8")
    except UnicodeEncodeError as exc:
        raise OperationError("El lote contiene texto Unicode inválido.") from exc
    if len(body) > LIMIT:
        raise OperationError("El cuerpo UTF-8 supera 256 KiB.")
    return batch, body


def validate_charges(cycle):
    for index, charge in enumerate(cycle["charges"], 1):
        if not isinstance(charge, dict) or charge.keys() != CHARGE_FIELDS:
            raise OperationError(f"Faltan o sobran campos en la compra {index}.")
        valid = (all(valid_text(charge[key]) for key in ("merchant", "name", "category"))
                 and valid_date(charge["date"]) and charge["date"] <= cycle["due_date"]
                 and (charge["time"] is None or valid_time(charge["time"]))
                 and valid_cents(charge["amount_cents"], 1)
                 and type(charge["processing"]) is bool)
        if not valid:
            raise OperationError(f"Revisa fecha, hora, conceptos, centavos y estado de la compra {index}.")


def ftps_settings():
    profile_name = os.environ.get("FINANCE_FTPS_PROFILE", "").strip()
    host = os.environ.get("FINANCE_FTPS_HOST", "").strip().lower()
    if not profile_name or not host:
        raise OperationError("Configura FINANCE_FTPS_PROFILE y FINANCE_FTPS_HOST para esta ejecución.")
    labels = host.split(".")
    if (len(host) > 253 or len(labels) < 2 or
            not all(re.fullmatch(r"[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?", label) for label in labels)):
        raise OperationError("FINANCE_FTPS_HOST debe ser un nombre DNS completo del hosting.")
    return profile_name, host


def matching_ftp_destination(saved_host, host):
    if saved_host == host:
        return True
    site_domain = SITE.split(".", 1)[1]
    if saved_host not in {SITE, site_domain, "ftp." + site_domain}:
        return False
    saved_addresses = socket.gethostbyname_ex(saved_host)[2]
    host_addresses = socket.gethostbyname_ex(host)[2]
    if set(saved_addresses).intersection(host_addresses):
        return True
    # En hosting compartido el alias del sitio puede apuntar a una IP distinta
    # del nombre canónico que presenta el certificado del mismo servidor.
    for address in saved_addresses:
        try:
            reverse, aliases, _ = socket.gethostbyaddr(address)
        except socket.herror:
            continue
        if host in {name.lower().rstrip(".") for name in [reverse, *aliases]}:
            return True
    return False


def profile_login(profile_name, host):
    location = Path(os.environ["APPDATA"]) / "FileZilla" / "sitemanager.xml"
    profiles = [node for node in ET.parse(location).iter("Server")
                if node.findtext("Name") == profile_name]
    if len(profiles) != 1:
        raise OperationError("El nombre configurado debe identificar un único perfil en FileZilla.")
    profile = profiles[0]
    if not matching_ftp_destination(profile.findtext("Host", "").lower().rstrip("."), host):
        raise OperationError("El destino guardado del perfil difiere del hosting de Finanzas.")
    if (profile.findtext("Port") or "21") != "21":
        raise OperationError("Revisa el puerto de FTPS explícito del perfil.")
    user = profile.findtext("User")
    password = profile.find("Pass")
    if not user or password is None or not password.text:
        raise OperationError("El perfil FTPS carece de datos de acceso utilizables.")
    if password.get("encoding") == "base64":
        try:
            return user, base64.b64decode(password.text, validate=True).decode("utf-8")
        except (ValueError, binascii.Error) as exc:
            raise OperationError("No se pudo interpretar el acceso del perfil FTPS.") from exc
    if password.get("encoding") in (None, ""):
        return user, password.text
    raise OperationError("El perfil FTPS está protegido por un método que requiere al operador.")


def provision(token, body, context, allow_apply):
    record = {
        "token_sha256": hashlib.sha256(token.encode("ascii")).hexdigest(),
        "body_sha256": hashlib.sha256(body).hexdigest(),
        "expires_at": int(time.time()) + 600,
        "allow_apply": allow_apply,
    }
    approval = json.dumps(record, separators=(",", ":")).encode("ascii")
    profile_name, host = ftps_settings()
    user, password = profile_login(profile_name, host)
    with ftplib.FTP_TLS(context=context, timeout=25) as ftp:
        ftp.connect(host, 21)
        ftp.login(user, password)
        ftp.prot_p()
        ftp.storbinary("STOR " + MANIFEST, io.BytesIO(approval))
        observed = bytearray()

        def receive(chunk):
            if len(observed) + len(chunk) > 1024:
                raise OperationError("El manifiesto privado supera el tamaño previsto.")
            observed.extend(chunk)

        ftp.retrbinary("RETR " + MANIFEST, receive, blocksize=1024)
        if observed != approval:
            raise OperationError("La autorización cambió durante la carga. No se envió el lote.")


def post_operation(mode, token, body, context):
    connection = http.client.HTTPSConnection(SITE, 443, context=context, timeout=35)
    try:
        connection.request("POST", "/api/finance/credit-statements/" + mode, body, {
            "Authorization": "Bearer " + token,
            "Content-Type": "application/json",
            "Accept": "application/json",
        })
        with connection.getresponse() as response:
            if response.status != 200:
                raise OperationError(f"Finanzas respondió HTTP {response.status} en {mode}.")
            if response.headers.get_content_type() != "application/json":
                raise OperationError(f"Finanzas devolvió un contenido inesperado en {mode}.")
            raw = response.read(LIMIT + 1)
            if len(raw) > LIMIT:
                raise OperationError("La respuesta supera el tamaño previsto.")
    finally:
        connection.close()
    envelope = read_json(raw)
    if not isinstance(envelope, dict) or envelope.get("ok") is not True:
        raise OperationError(f"Finanzas no confirmó la etapa {mode}.")
    return envelope.get("result")


def verified_result(result, mode, batch):
    expected = batch["expected_balance_cents"]
    if not isinstance(result, dict) or result.get("mode") != mode:
        raise OperationError("La respuesta no confirmó el modo solicitado.")
    totals = {}
    for key in ("before_cents", "projected_cents", "after_cents", "expected_balance_cents"):
        value = result.get(key)
        if not valid_cents(value, 0):
            raise OperationError("La respuesta contiene saldos sin verificar.")
        totals[key] = value
    if totals["projected_cents"] != expected or totals["expected_balance_cents"] != expected:
        raise OperationError("El saldo proyectado por Finanzas difiere del esperado.")
    if mode != "preview" and totals["after_cents"] != expected:
        raise OperationError("El saldo registrado difiere del esperado.")
    if mode == "preview" and totals["before_cents"] != totals["after_cents"]:
        raise OperationError("El saldo cambió durante la previsualización.")
    outcomes = {"preview": {"existing", "missing"}, "apply": {"existing", "created"}, "verify": {"existing"}}
    receipt = {"mode": mode, **totals}
    for group in ("charges", "refunds"):
        if group not in batch:
            continue
        returned = result.get(group)
        if not isinstance(returned, list) or len(returned) != len(batch[group]):
            raise OperationError("El recuento de operaciones difiere del lote enviado.")
        receipt[group] = []
        identity = ("date", "time", "name", "amount_cents") if group == "charges" else ("date", "reference", "amount_cents")
        for actual, sent in zip(returned, batch[group]):
            if (not isinstance(actual, dict) or type(actual.get("amount_cents")) is not int
                    or not all(k in actual and actual[k] == sent[k] for k in identity)):
                raise OperationError("Una operación de la respuesta difiere del lote enviado.")
            outcome = actual.get("result")
            if type(outcome) is not str or outcome not in outcomes[mode]:
                raise OperationError("Finanzas devolvió un estado inesperado para una operación.")
            record_id = actual.get("id")
            if (outcome == "missing" and record_id is not None) or (
                    outcome != "missing" and (type(record_id) is not int or record_id < 1)):
                raise OperationError("No se pudo verificar el folio de la operación.")
            row = {"amount_cents": sent["amount_cents"], "id": record_id, "result": outcome}
            if group == "charges":
                row["time"] = sent["time"]
            else:
                original = actual.get("original_credit_id")
                if ("purchase" in sent and (type(original) is not int or original < 1)) or (
                        "purchase" not in sent and original is not None):
                    raise OperationError("No se pudo verificar la compra de origen.")
                row.update(reference=sent["reference"], original_credit_id=original)
            receipt[group].append(row)
    if "next_cycle" in batch:
        following = batch["next_cycle"]
        reported = result.get("next_cycle")
        verified = verified_result(reported, mode, following)
        moves = reported.get("moves")
        if (reported.get("due_date") != following["due_date"] or not isinstance(moves, list)
                or len(moves) != len(following["moves"])):
            raise OperationError("El vencimiento o los traslados difieren del lote.")
        verified.update(due_date=reported["due_date"], moves=[])
        valid_states = {"preview": {"existing", "pending"}, "apply": {"existing", "moved"}, "verify": {"existing"}}
        transferred = 0
        for actual, sent in zip(moves, following["moves"]):
            if (not isinstance(actual, dict) or type(actual.get("id")) is not int
                    or type(actual.get("amount_cents")) is not int or not all(actual.get(k) == sent[k] for k in MOVE_FIELDS)
                    or not isinstance(actual.get("result"), str) or actual["result"] not in valid_states[mode]):
                raise OperationError("Un traslado no corresponde a la compra autorizada.")
            if actual["result"] != "existing":
                transferred += sent["amount_cents"]
            verified["moves"].append({k: actual[k] for k in ("id", "amount_cents", "result")})
        for cycle, difference in ((receipt, -transferred), (verified, transferred)):
            added = sum(c["amount_cents"] for c in cycle["charges"] if c["result"] != "existing")
            if cycle["before_cents"] + difference + added != cycle["projected_cents"]:
                raise OperationError("Los cargos y traslados no explican el saldo de ambos cortes.")
        receipt["next_cycle"] = verified
    return receipt


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument("--preview", action="store_true", help="Previsualizar el lote (predeterminado).")
    modes.add_argument("--apply", action="store_true", help="Previsualizar, registrar y verificar el lote.")
    modes.add_argument("--verify", action="store_true", help="Verificar las compras registradas.")
    args = parser.parse_args()
    mode = "entrada"
    try:
        batch, body = read_batch(sys.stdin.buffer)
        context = ssl.create_default_context()
        token = secrets.token_urlsafe(32)
        mode = "autorización FTPS"
        provision(token, body, context, allow_apply=args.apply)
        steps = ["preview", "apply", "verify"] if args.apply else ["verify" if args.verify else "preview"]
        for mode in steps:
            result = post_operation(mode, token, body, context)
            receipt = verified_result(result, mode, batch)
            print(json.dumps(receipt, ensure_ascii=True), flush=True)
        return 0
    except (OperationError, OSError, ftplib.Error, EOFError, KeyError, ET.ParseError, http.client.HTTPException) as exc:
        reason = str(exc) if isinstance(exc, OperationError) else type(exc).__name__
        print(f"La operación se detuvo en {mode}. {reason}", file=sys.stderr)
        if mode in ("apply", "verify"):
            print("Antes de volver a aplicar, verifica el mismo lote con --verify.", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
