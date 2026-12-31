// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Whether a day could be explained, and why not: the `state` of GET /owner/reports/day-story.
/// | |.
/// |---|.
/// | `future` <br/> The day has not come yet |.
/// | `open` <br/> The day is not over: a shift of it is still open, or today's was not opened yet |.
/// | `no_sales` <br/> Nothing was sold on the day |.
/// | `no_base` <br/> No ordinary finished day with sales among the same weekdays of the four weeks before |.
/// | `base_open` <br/> The same weekday before (`base_date`) has a shift nobody closed, and there is no other day to compare with |.
/// | `compared` <br/> Compared with `base_date` |.
@JsonEnum()
enum StoryState {
  @JsonValue('future')
  future('future'),
  @JsonValue('open')
  open('open'),
  @JsonValue('no_sales')
  noSales('no_sales'),
  @JsonValue('no_base')
  noBase('no_base'),
  @JsonValue('base_open')
  baseOpen('base_open'),
  @JsonValue('compared')
  compared('compared'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const StoryState(this.json);

  factory StoryState.fromJson(String json) =>
      values.firstWhere((e) => e.json == json, orElse: () => $unknown);

  final String? json;
  String toJson() {
    final value = json;
    if (value == null) {
      throw StateError(
        'Cannot convert enum value with null JSON representation to String. '
        'This usually happens for \$unknown or @JsonValue(null) entries.',
      );
    }
    return value as String;
  }

  @override
  String toString() => json?.toString() ?? super.toString();

  /// Returns all defined enum values excluding the $unknown value.
  static List<StoryState> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
