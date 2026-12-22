// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event4.dart';
import 'summary11.dart';
import 'rows12.dart';
import 'entries5.dart';
import 'cancellation2.dart';

part 'data279.g.dart';

@JsonSerializable()
class Data279 {
  const Data279({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data279.fromJson(Map<String, Object?> json) =>
      _$Data279FromJson(json);

  final Event4 event;
  final Summary11 summary;
  final List<Rows12> rows;
  final List<Entries5> entries;
  final Cancellation2? cancellation;

  Map<String, Object?> toJson() => _$Data279ToJson(this);
}
