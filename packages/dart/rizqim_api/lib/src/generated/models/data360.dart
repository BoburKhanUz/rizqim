// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event4.dart';
import 'summary12.dart';
import 'rows13.dart';
import 'entries7.dart';
import 'cancellation2.dart';

part 'data360.g.dart';

@JsonSerializable()
class Data360 {
  const Data360({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data360.fromJson(Map<String, Object?> json) =>
      _$Data360FromJson(json);

  final Event4 event;
  final Summary12 summary;
  final List<Rows13> rows;
  final List<Entries7> entries;
  final Cancellation2? cancellation;

  Map<String, Object?> toJson() => _$Data360ToJson(this);
}
