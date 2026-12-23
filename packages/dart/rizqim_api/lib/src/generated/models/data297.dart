// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event.dart';
import 'summary11.dart';
import 'rows11.dart';
import 'entries4.dart';
import 'cancellation.dart';

part 'data297.g.dart';

@JsonSerializable()
class Data297 {
  const Data297({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data297.fromJson(Map<String, Object?> json) =>
      _$Data297FromJson(json);

  final Event event;
  final Summary11 summary;
  final List<Rows11> rows;
  final List<Entries4> entries;
  final Cancellation? cancellation;

  Map<String, Object?> toJson() => _$Data297ToJson(this);
}
