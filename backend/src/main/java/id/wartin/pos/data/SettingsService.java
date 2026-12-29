package id.wartin.pos.data;

import id.wartin.pos.rules.JsNumbers;
import id.wartin.pos.rules.WartinDates;
import id.wartin.pos.settings.DefaultSettings;
import id.wartin.pos.web.ApiException;
import java.time.Instant;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;

@Service
public class SettingsService {
    private final CollectionsRepository repo;

    public SettingsService(CollectionsRepository repo) {
        this.repo = repo;
    }

    public Map<String, String> readSettings() {
        Map<String, String> settings = DefaultSettings.values();
        for (Map<String, Object> row : repo.readSettings()) {
            settings.put((String) row.get("key"), (String) row.get("value"));
        }
        return settings;
    }

    public Map<String, String> payloadSettings(Map<String, Object> payload) {
        Object nested = payload.get("settings");
        if (nested != null && !(nested instanceof Map<?, ?>)) {
            throw new ApiException(400, "Format pengaturan tidak valid.");
        }
        Map<?, ?> values = nested instanceof Map<?, ?> map ? map : payload;
        Map<String, String> settings = new LinkedHashMap<>();
        for (String key : DefaultSettings.values().keySet()) {
            if (!values.containsKey(key)) continue;
            Object value = values.get(key);
            if (value != null && !(value instanceof String || value instanceof Number || value instanceof Boolean)) {
                throw new ApiException(400, "Nilai pengaturan tidak valid.");
            }
            settings.put(key, value == null ? "" : value.toString());
        }
        return settings;
    }

    @Transactional
    public void writeSettings(Map<String, String> settings) {
        repo.writeSettings(settings);
    }

    public Map<String, Object> bootstrap(String role) {
        boolean managesStore = "owner".equals(role) || "admin".equals(role);
        boolean sales = managesStore || "kasir".equals(role);
        boolean inventory = managesStore || "staf-gudang".equals(role);
        Map<String, Object> meta = inventory ? repo.readOpnameMeta() : Map.of();
        if (meta == null) meta = Map.of();
        Map<String, Object> data = new LinkedHashMap<>();
        data.put("settings", readSettings());
        data.put("products", sales ? repo.readProducts() : List.of());
        data.put("categories", sales ? repo.readCategories() : List.of());
        data.put("discounts", sales ? repo.readDiscounts() : List.of());
        data.put("ingredients", inventory ? repo.readIngredients() : sales ? repo.readIngredientAvailability() : List.of());
        data.put("incoming", inventory ? repo.readIncoming() : List.of());
        data.put("opname", Map.of("code", meta.getOrDefault("code", ""), "officer", meta.getOrDefault("officer", ""),
            "started", meta.getOrDefault("started", ""), "rows", inventory ? repo.readOpnameRows() : List.of()));
        data.put("transactions", sales ? repo.recentTransactions(Integer.MAX_VALUE) : List.of());
        if (sales) {
            Number order = JsNumbers.orZero(repo.readMeta("order_number"));
            data.put("orderNumber", order.longValue() == 0 ? 42 : order);
        }
        data.put("fetchedAt", WartinDates.isoInstant(Instant.now()));
        return data;
    }
}
