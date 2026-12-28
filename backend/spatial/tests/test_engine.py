"""python -m unittest discover -s tests   (in backend/spatial, with .venv)"""
import json
import pathlib
import subprocess
import sys
import tempfile
import unittest

import numpy as np
import shapely

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT))
from engine import around, statistics, surface  # noqa: E402
from engine.base import Projection, Refused  # noqa: E402

REF = json.loads((ROOT / "tests" / "reference.json").read_text())
XY, V = np.array(REF["xy"]), np.array(REF["v"])
WEIGHTS = {"distance": {"type": "distance", "distance": 2500}, "neighbours": {"type": "neighbours", "neighbours": 6}}
KRIGING = {"model": "spherical", "neighbours": 16, "auto": True}
IDW = {"power": 2, "neighbours": 12, "radius": None}
SURFACE = {"method": "idw", "idw": IDW, "kriging": KRIGING, "log": False, "least": 5, "extrapolate": False, "cell": 250, "max_distance": 5000}
SQUARE = shapely.box(1000, 1000, 9000, 9000)
P = Projection(90.4, 23.7)


def hot(statistic="gi", weights="distance", **more):
    return statistics.hotspots(V, XY, {"least": 8, "permutations": 999, "statistic": statistic, "weights": WEIGHTS[weights], "significance": 0.05, "fdr": True, **more}, 7)


class ProjectionTest(unittest.TestCase):
    def test_it_agrees_with_proj_and_comes_back(self):
        from rasterio.warp import transform
        lng, lat = np.array([90.4, 91.2, 88.9]), np.array([23.7, 25.1, 22.0])
        x, y = P.forward(lng, lat)
        ex, ey = transform("EPSG:4326", P.proj4, lng, lat)
        np.testing.assert_allclose(x, ex, atol=1e-3)
        np.testing.assert_allclose(y, ey, atol=1e-3)
        back = P.inverse(x, y)
        np.testing.assert_allclose(back[0], lng, atol=1e-9)
        np.testing.assert_allclose(back[1], lat, atol=1e-9)


class StatisticsTest(unittest.TestCase):
    def test_global_moran_matches_esda(self):
        for kind, settings in WEIGHTS.items():
            m = statistics.moran(V, statistics.weights(XY, settings))
            np.testing.assert_allclose([m[k] for k in ("i", "expected", "variance", "z", "p")], REF[kind]["moran"], rtol=1e-6)

    def test_gi_star_and_local_moran_match_esda(self):
        for kind in WEIGHTS:
            np.testing.assert_allclose(hot("gi", kind)["index"], REF[kind]["gi"], rtol=2e-5, atol=1e-5)
            np.testing.assert_allclose(hot("local_moran", kind)["index"], REF[kind]["local"], rtol=2e-5, atol=1e-5)

    def test_p_values_match_esda_within_the_noise_of_permutations(self):
        found = hot("local_moran", permutations=9999)
        # esda reports one side; both sides are twice that.
        np.testing.assert_allclose(found["p"], np.minimum(1, 2 * np.array(REF["distance"]["local_p"])), atol=0.03)

    def test_the_same_seed_gives_the_same_result(self):
        self.assertEqual(hot(), hot())

    def test_correction_never_finds_more(self):
        found = hot()
        self.assertGreater(found["significant_before"], 0)
        self.assertLessEqual(found["significant_after"], found["significant_before"])
        self.assertTrue(all(c >= p - 1e-9 for c, p in zip(found["p_corrected"], found["p"])))

    def test_too_few_sites_and_equal_values_are_refused(self):
        settings = {"least": 8, "permutations": 99, "statistic": "gi", "weights": WEIGHTS["distance"], "significance": 0.05, "fdr": True}
        with self.assertRaisesRegex(Refused, "at least 8"):
            statistics.hotspots(V[:7], XY[:7], settings, 1)
        with self.assertRaisesRegex(Refused, "same value"):
            statistics.hotspots(np.ones(60), XY, settings, 1)

    def test_a_site_without_neighbours_has_no_result(self):
        xy = np.vstack([XY, [90000, 90000]])
        found = statistics.hotspots(np.append(V, 3.0), xy, {"least": 8, "permutations": 99, "statistic": "gi", "weights": WEIGHTS["distance"], "significance": 0.05, "fdr": True}, 1)
        self.assertIsNone(found["index"][-1])
        self.assertEqual(("none", 1), (found["kinds"][-1], found["without_neighbours"]))

    def test_the_suggested_distance_gives_every_site_a_neighbour(self):
        w = statistics.weights(XY, {"type": "distance", "distance": statistics.suggested_distance(XY)})
        self.assertGreaterEqual(np.asarray(w.sum(1)).min(), 1)

    def test_classes(self):
        v = np.array([1, 2, 3, 10, 11, 12, 50, 51.0])
        self.assertEqual([3, 12], statistics.breaks_of(v, "natural", 3, None))
        self.assertEqual([17.6666666667, 34.3333333333], statistics.breaks_of(v, "equal", 3, None))
        self.assertEqual([10.5], statistics.breaks_of(v, "quantile", 2, None))
        found = statistics.distribution(v, np.column_stack([v, v]), {"classes": "given", "class_count": 2, "breaks": [10], "limit": 10, "least": 8, "weights": {"type": "neighbours", "neighbours": 2}})
        self.assertEqual([0, 0, 0, 0, 1, 1, 1, 1], found["classes"])  # a value at the limit is not above it
        self.assertEqual((4, 0.5), (found["summary"]["above_limit"], found["summary"]["share_above"]))
        self.assertEqual(8, sum(found["histogram"]["counts"]))


class SurfaceTest(unittest.TestCase):
    def test_kriging_matches_pykrige(self):
        t = np.array(REF["targets"])
        for model in ("spherical", "exponential", "gaussian"):
            k = surface.Kriging(XY, V, {"model": model, "neighbours": 16, "auto": False, "sill": 1.3, "nugget": 0.1, "range": 4000}, 1)
            z, s2, _ = k.at(t)
            np.testing.assert_allclose(z, REF[model]["z"], rtol=1e-6)
            np.testing.assert_allclose(s2, REF[model]["ss"], rtol=1e-6)
            np.testing.assert_allclose(surface.Kriging(XY, V, {"model": model, "neighbours": 16, "auto": True}, 1).p, REF[model]["fit"], rtol=1e-4)

    def test_both_methods_give_the_measured_value_at_a_site(self):
        np.testing.assert_allclose(surface.Idw(XY, V, IDW).at(XY)[0], V)
        np.testing.assert_allclose(surface.Kriging(XY, V, KRIGING, 1).at(XY)[0], V, rtol=1e-6)

    def test_idw_by_hand(self):
        found = surface.Idw(np.array([[0, 0], [3, 0], [0, 100.0]]), np.array([10, 40, 7.0]), {"power": 2, "neighbours": 2, "radius": 50}).at(np.array([[1.0, 0], [500, 500]]))[0]
        self.assertAlmostEqual((10 / 1 + 40 / 4) / (1 + 1 / 4), found[0])
        self.assertTrue(np.isnan(found[1]))  # nothing within the radius

    def test_validation_leaves_the_tested_site_out(self):
        for method in ("idw", "kriging"):
            found = surface.validate(XY, V, {**SURFACE}, 1)[method]
            i = 11
            rest = np.arange(60) != i
            model = surface.Idw(XY[rest], V[rest], IDW) if method == "idw" else surface.Kriging(XY, V, KRIGING, 1)
            if method == "kriging":
                p = model.p
                model = surface.Kriging(XY[rest], V[rest], {**KRIGING, "auto": False, "sill": p[0] + p[2], "nugget": p[2], "range": p[1]}, 1)
            self.assertAlmostEqual(model.at(XY[i:i + 1])[0][0], found["predicted"][i], places=4)
            e = np.array(found["predicted"]) - V
            np.testing.assert_allclose([found["me"], found["mae"], found["rmse"]], [e.mean(), np.abs(e).mean(), np.sqrt((e**2).mean())], rtol=1e-3)

    def test_the_log_transform_goes_back_to_the_mean(self):
        y, back = surface.scale_of({"log": True}, V)
        k = surface.Kriging(XY, y, {**KRIGING, "neighbours": 60, "auto": False, "sill": 0.5, "nugget": 0.1, "range": 3000}, 1)
        e, s2, m = k.at(np.array([[5000.0, 5000]]))
        # (C0 - w'Cw) / 2 is what an unbiased mean needs; from the weights themselves:
        c = lambda d: 0.5 - k.gamma(d)
        a = np.ones((61, 61)); a[:60, :60] = k.gamma(np.sqrt(((XY[:, None] - XY) ** 2).sum(-1))); a[60, 60] = 0
        b = np.append(k.gamma(np.sqrt(((XY - [5000, 5000]) ** 2).sum(1))), 1)
        w = np.linalg.solve(a, b)[:60]
        need = (0.5 - w @ c(np.sqrt(((XY[:, None] - XY) ** 2).sum(-1))) @ w) / 2
        self.assertAlmostEqual(np.exp(e[0] + need), back(e, s2, m)[0], places=8)
        np.testing.assert_allclose(np.exp(k.at(XY)[0]), V, rtol=1e-6)

    def test_nothing_outside_the_study_area_or_far_from_sites(self):
        result, grid, values, _, away, _ = surface.interpolate(XY, V, SQUARE, SURFACE, 1, 40000)
        c = grid.centres()
        shown = np.isfinite(values)
        self.assertTrue(shapely.contains_xy(SQUARE, *c[shown].T).all())
        self.assertAlmostEqual(result["covered_km2"], shown.sum() * 0.0625, places=5)
        far = surface.interpolate(XY, V, SQUARE, {**SURFACE, "max_distance": 600}, 1, 40000)
        self.assertLessEqual(np.nanmax(far[4]), 600)
        self.assertLess(far[0]["cells"], result["cells"])
        big = shapely.box(-5000, -5000, 15000, 15000)
        hull = shapely.convex_hull(shapely.multipoints(XY))
        _, g, val, *_ = surface.interpolate(XY, V, big, SURFACE, 1, 40000)
        self.assertTrue(shapely.contains_xy(hull, *g.centres()[np.isfinite(val)].T).all())  # extrapolation is off

    def test_too_many_cells_and_impossible_surfaces_are_refused(self):
        with self.assertRaisesRegex(Refused, "more than the limit"):
            surface.interpolate(XY, V, SQUARE, {**SURFACE, "cell": 5}, 1, 40000)
        with self.assertRaisesRegex(Refused, "same value"):
            surface.interpolate(XY, np.ones(60), SQUARE, SURFACE, 1, 40000)
        line = np.column_stack([np.arange(60) * 100.0, np.arange(60) * 100.0])
        with self.assertRaisesRegex(Refused, "one line"):
            surface.interpolate(line, V, SQUARE, SURFACE, 1, 40000)
        with self.assertRaisesRegex(Refused, "logarithm"):
            surface.interpolate(XY, V - 5, SQUARE, {**SURFACE, "log": True}, 1, 40000)

    def test_contours_stop_at_empty_cells(self):
        _, grid, values, *_ = surface.interpolate(XY, V, SQUARE.difference(shapely.box(4000, 4000, 6000, 6000)), SURFACE, 1, 40000)
        found = surface.contours(values, grid, {"levels": "auto", "filled": True, "smoothing": 1}, P)
        hole = P.to_geojson(shapely.box(4300, 4300, 5700, 5700))
        hole = shapely.from_geojson(json.dumps(hole))
        self.assertGreater(len(found["lines"]), 2)
        for row in found["lines"] + found["bands"]:
            self.assertLess(shapely.intersection(shapely.from_geojson(json.dumps(row["geometry"])), hole).area, 1e-12)
            self.assertFalse(shapely.from_geojson(json.dumps(row["geometry"])).crosses(hole))

    def test_zone_areas_add_up_to_the_covered_area(self):
        area = SQUARE.difference(shapely.box(4000, 4000, 6000, 6000))
        result, grid, values, error, away, estimate = surface.interpolate(XY, V, area, {**SURFACE, "method": "kriging"}, 1, 40000)
        found = surface.zones(values, grid, [1.5, 3], XY, V, result["area_km2"], away, estimate, error, False, P, [{"name": "West", "level": "District", "shape": shapely.box(0, 0, 5000, 10000)}])
        self.assertAlmostEqual(sum(z["km2"] for z in found["zones"]), result["covered_km2"], places=5)
        self.assertAlmostEqual(sum(z["share_of_covered"] for z in found["zones"]), 1, places=6)
        self.assertEqual(60, sum(z["sites_measured"] for z in found["zones"]))
        for z in found["zones"]:
            shape = P.to_metres(shapely.from_geojson(json.dumps(z["geometry"])))
            self.assertAlmostEqual(shape.area / 1e6, z["km2"], delta=z["km2"] * 1e-3)
            self.assertLess(shapely.intersection(shape, shapely.box(4300, 4300, 5700, 5700)).area, 1)
        self.assertGreater(found["uncertain"]["km2"], 0)

    def test_density_adds_up_to_the_number_of_sites(self):
        grid = surface.density(XY, V, {"radius": 1500, "weight": "none", "cell": 100}, 40000)["grid"]
        self.assertAlmostEqual(sum(x or 0 for x in grid["values"]) * 0.01, 60, delta=0.3)

    def test_chance_above_a_limit(self):
        found = surface.exceedance(np.array([5.0, 7, np.nan]), np.array([1.0, 1, np.nan]), 5, False)
        self.assertAlmostEqual(0.5, found[0])
        self.assertAlmostEqual(0.97725, found[1], places=5)
        self.assertTrue(np.isnan(found[2]))


class AroundTest(unittest.TestCase):
    XY = np.array([[0, 0], [400, 0], [900, 0], [1500, 0], [5000, 0], [0, 499.0], [0, 501]])
    V = np.array([9, 8, 5, 4, 1, 7, 6.0])

    def test_rings_by_hand_count_every_site_once(self):
        source = shapely.points([[0, 0], [100, 0]])
        found = around.buffers(self.XY, self.V, source, [None, None], {"rings": [500, 1000, 2000], "merged": True, "limit": 5}, None, P)
        self.assertEqual([3, 2, 1], [r["count"] for r in found["rings"]])
        self.assertEqual([8, 5.5, 4], [r["mean"] for r in found["rings"]])
        self.assertEqual((6, 1), (found["compare"]["inside"]["count"], found["compare"]["outside"]["count"]))
        self.assertIn("at least 3", found["compare"]["refused"])

    def test_ring_areas(self):
        found = around.buffers(self.XY, self.V, shapely.points([[0, 0]]), [None], {"rings": [500, 1000], "merged": True}, None, P)
        self.assertAlmostEqual(np.pi * 0.25, found["rings"][0]["km2"], delta=0.002)
        self.assertAlmostEqual(np.pi * 0.75, found["rings"][1]["km2"], delta=0.006)

    def test_a_source_site_is_not_in_its_own_buffer(self):
        found = around.buffers(self.XY, self.V, shapely.points([[0, 0]]), [0], {"rings": [500], "merged": False}, None, P)
        self.assertEqual((2, 1), (found["rings"][0]["count"], found["excluded_sources"]))
        self.assertEqual(2, found["separate"][0]["rings"][0]["count"])

    def test_land_use_does_not_count_overlaps_twice(self):
        shapes = np.array([shapely.box(-100, -100, 100, 100), shapely.box(0, -100, 100, 100), shapely.box(-1e4, -1e4, -9e3, -9e3)])
        found = around.buffers(self.XY, self.V, shapely.points([[0, 0]]), [None], {"rings": [500], "merged": True}, (shapes, ["farm", "farm", "far"], shapely.STRtree(shapes)), P)
        self.assertEqual([("farm", 0.04)], [(r["class"], round(r["km2"], 6)) for r in found["rings"][0]["land_use"]])

    def test_distances_by_hand_and_spearman(self):
        river = shapely.linestrings([[-1000, -300], [9000, -300]])
        found = around.distances(self.XY, self.V, [{"key": "river", "shapes": np.array([river]), "names": ["Test"]}, {"key": "road", "shapes": np.array([shapely.points(0, 0)]), "names": [None]}, {"key": "lake", "shapes": np.array([]), "names": []}], 2000)
        river, road, lake = found["targets"]
        self.assertEqual([300, 300, 300, 300, 300, 799, 801], river["metres"])
        self.assertEqual([0, 400, 900, 1500, None, 499, 501], road["metres"])
        self.assertEqual((-1, 6), (road["rho"], road["n"]))
        self.assertEqual(0, lake["found"])
        self.assertEqual(2, found["neighbours"]["min"])


class WorkerTest(unittest.TestCase):
    def ask(self, task, settings, **more):
        lng, lat = P.inverse(XY[:, 0], XY[:, 1])
        job = {"task": task, "centre": [90.4, 23.7], "points": {"lng": lng.tolist(), "lat": lat.tolist(), "value": V.tolist()}, "settings": settings, "seed": 3, "max_cells": 40000, "max_memory_mb": 1500, "area": None, **more}
        done = subprocess.run([sys.executable, str(ROOT / "worker.py")], input=json.dumps(job), capture_output=True, text=True, cwd=ROOT, timeout=60)
        self.assertEqual(0, done.returncode, done.stderr[-800:])
        return json.loads(done.stdout)

    def test_from_json_to_json(self):
        zones = self.ask("zones", {**SURFACE, "method": "kriging", "breaks": [2], "limit": 2}, districts=[])
        self.assertEqual(2, len(zones["result"]["zones"]))
        self.assertEqual("1.0", zones["software"]["method"])
        chance = [c for c in zones["result"]["grid"]["chance"] if c is not None]
        self.assertTrue(min(chance) >= 0 and max(chance) <= 1)
        with tempfile.TemporaryDirectory() as folder:
            path = str(pathlib.Path(folder) / "a.tif")
            self.ask("geotiff", {}, grid=zones["result"]["grid"], tags={"unit": "mg/L"}, path=path)
            import rasterio
            with rasterio.open(path) as file:
                grid = zones["result"]["grid"]
                self.assertEqual((grid["nx"], grid["ny"], 4), (file.width, file.height, file.count))
                x, y = grid["x0"] + 10.5 * grid["cell"], grid["y0"] + 12.5 * grid["cell"]
                self.assertAlmostEqual(grid["values"][12 * grid["nx"] + 10], float(next(file.sample([(x, y)]))[0]), places=3)

    def test_a_refusal_is_an_answer(self):
        self.assertIn("at least 80 sites", self.ask("hotspots", {"least": 80, "permutations": 99, "statistic": "gi", "weights": WEIGHTS["distance"], "significance": 0.05, "fdr": True})["refused"])

    def test_the_memory_limit_holds(self):
        self.assertIn("more memory", self.ask("hotspots", {"least": 8, "permutations": 20_000_000, "statistic": "gi", "weights": WEIGHTS["distance"], "significance": 0.05, "fdr": True}, max_memory_mb=250)["refused"])

    def test_suggestions(self):
        found = self.ask("suggest", {})["result"]
        self.assertGreater(found["cell"], 0)
        self.assertGreater(found["max_distance"], found["nearest_median"])


class ProjectionTest(unittest.TestCase):
    def test_a_long_line_follows_its_parallel(self):
        """Two points 100 km apart: 86 m off in the middle when only they are turned into metres."""
        p = Projection(90.4, 23.75)
        line = p.to_metres(shapely.linestrings([[90.0, 23.72], [91.0, 23.72]]))
        self.assertLess(shapely.distance(line, shapely.points(*p.forward(90.4, 23.72))), 0.1)


if __name__ == "__main__":
    unittest.main()
