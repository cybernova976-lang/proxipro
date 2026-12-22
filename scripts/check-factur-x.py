"""Contrôle local des factures Factur-X EN 16931 générées par Prokejem."""
import argparse
import hashlib
import subprocess
import sys
from importlib.util import find_spec
from pathlib import Path

from lxml import etree
from pypdf import PdfReader
from saxonche import PySaxonProcessor


def parse_xml(data):
    parser = etree.XMLParser(no_network=True, resolve_entities=False)
    root = etree.fromstring(data, parser=parser)
    if root.getroottree().docinfo.doctype:
        raise ValueError("DOCTYPE non autorisé")
    return root


def validate_pdf(path, args):
    run = subprocess.run(
        [args.java, "-jar", str(args.vera_jar.resolve()), "-f", "3b",
         "--format", "xml", str(path.resolve())],
        capture_output=True, timeout=100, check=True,
    )
    report = parse_xml(run.stdout)
    results = report.xpath('//*[local-name()="validationReport"]')
    return len(results) == 1 and results[0].get("isCompliant") == "true"


def embedded_invoice(path):
    reader = PdfReader(path)
    attachments = reader.attachments["factur-x.xml"]
    associated = [item.get_object() for item in reader.trailer["/Root"]["/AF"]]
    invoices = [item for item in associated if item.get("/F") == "factur-x.xml"]
    if len(attachments) != 1 or len(invoices) != 1:
        raise ValueError("Factur-X doit contenir un seul fichier factur-x.xml associé")
    if (invoices[0].get("/AFRelationship") != "/Alternative"
            or invoices[0]["/EF"]["/F"].get_data() != attachments[0]):
        raise ValueError("Liaison du fichier Factur-X incorrecte")
    return parse_xml(attachments[0])


def validate(path, args, processor, schema, styles):
    print(path.name, "SHA-256", hashlib.sha256(path.read_bytes()).hexdigest(), flush=True)
    valid = validate_pdf(path, args)
    print("  PDF/A-3b", "OK" if valid else "ÉCHEC")
    root = embedded_invoice(path)
    xml_valid = schema.validate(root)
    print("  XSD EN 16931", "OK" if xml_valid else "ÉCHEC")
    if not xml_valid:
        for error in schema.error_log:
            print("   ", error.type_name, "ligne", error.line)
        return False

    node = processor.parse_xml(xml_text=etree.tostring(root, encoding="unicode"))
    for name, style in styles.items():
        svrl = parse_xml(style.transform_to_string(xdm_node=node).encode())
        if etree.QName(svrl).localname != "schematron-output" or not svrl.xpath('//*[local-name()="fired-rule"]'):
            raise ValueError(f"{name} sans résultat exploitable")
        failures = svrl.xpath('//*[local-name()="failed-assert"]')
        print(" ", name, "OK" if not failures else "ÉCHEC")
        for rule in failures:
            print("   ", rule.get("id"), rule.get("flag", ""), rule.get("location", ""))
        valid = valid and not failures
    return valid


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("invoices", nargs="+", type=Path)
    parser.add_argument("--vera-jar", required=True, type=Path, help="Fichier cli-*.jar de veraPDF")
    parser.add_argument("--java", default="java")
    args = parser.parse_args()
    base = Path(find_spec("facturx").origin).parent / "xsd_and_schematron"
    en = base / "facturx-en16931"
    schema = etree.XMLSchema(etree.parse(str(en / "Factur-X_EN16931.xsd")))
    files = {
        "EN 16931": en / "FACTUR-X_EN16931.xslt",
        "FR CTC": base / "cii-schematron-fr-ctc" / "BR-FR-Flux2-Schematron-CII.xslt",
    }
    valid = True
    with PySaxonProcessor(license=False) as processor:
        compiler = processor.new_xslt30_processor()
        styles = {k: compiler.compile_stylesheet(stylesheet_file=str(v)) for k, v in files.items()}
        for path in args.invoices:
            try:
                valid = validate(path, args, processor, schema, styles) and valid
            except Exception as exc:
                print(f"  CONTRÔLE INCOMPLET ({type(exc).__name__}) {exc}", file=sys.stderr)
                valid = False
    return 0 if valid else 1


if __name__ == "__main__":
    sys.exit(main())
