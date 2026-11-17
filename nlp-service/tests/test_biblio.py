"""Bibliographic data comes from the PDF's own text, character for character."""
import fixtures
from app import biblio, extract


def _pdf():
    data = fixtures.build_pdf()
    pages, _ = extract.extract_pages(data)
    return data, pages


def test_fields_are_read_from_the_title_page():
    data, pages = _pdf()
    found = biblio.extract(data, pages)
    assert found["title"] == {"value": fixtures.TITLE, "page": 1}
    assert [a["value"] for a in found["authors"]] == fixtures.AUTHORS
    assert found["authors"][0]["family"] == "Santos" and found["authors"][0]["given"] == "Maria Clara"
    assert found["year"]["value"] == fixtures.YEAR
    assert found["institution"]["value"].startswith(fixtures.INSTITUTION)
    assert found["degree"]["value"] == fixtures.DEGREE
    assert found["adviser"]["value"] == "Prof. Jose P. Rizal"


def test_every_value_is_a_verbatim_substring_of_its_page():
    data, pages = _pdf()
    found = biblio.extract(data, pages)
    values = [found["title"], found["year"], found["institution"], found["degree"], found["adviser"], *found["authors"]]
    for item in values:
        assert item["value"] in biblio.norm(pages[item["page"] - 1]), item


def test_missing_fields_are_left_out_not_invented():
    import pymupdf

    doc = pymupdf.open()
    page = doc.new_page()
    page.insert_text((72, 100), "A page without any title page details at all, only body text.", fontsize=10)
    found = biblio.extract(doc.tobytes(), None)
    assert "authors" not in found and "year" not in found and "degree" not in found and "adviser" not in found
