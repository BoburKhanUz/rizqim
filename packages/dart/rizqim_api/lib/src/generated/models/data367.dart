// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event.dart';
import 'summary11.dart';
import 'rows11.dart';
import 'entries6.dart';
import 'cancellation.dart';

part 'data367.g.dart';

@JsonSerializable()
class Data367 {
  const Data367({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data367.fromJson(Map<String, Object?> json) =>
      _$Data367FromJson(json);

  final Event event;
  final Summary11 summary;
  final List<Rows11> rows;
  final List<Entries6> entries;
  final Cancellation? cancellation;

  Map<String, Object?> toJson() => _$Data367ToJson(this);
}
