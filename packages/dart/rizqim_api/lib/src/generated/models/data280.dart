// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event5.dart';
import 'summary12.dart';
import 'rows13.dart';
import 'entries6.dart';
import 'cancellation3.dart';

part 'data280.g.dart';

@JsonSerializable()
class Data280 {
  const Data280({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data280.fromJson(Map<String, Object?> json) =>
      _$Data280FromJson(json);

  final Event5 event;
  final Summary12 summary;
  final List<Rows13> rows;
  final List<Entries6> entries;
  final Cancellation3? cancellation;

  Map<String, Object?> toJson() => _$Data280ToJson(this);
}
