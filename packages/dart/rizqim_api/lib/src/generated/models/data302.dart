// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event4.dart';
import 'summary12.dart';
import 'rows13.dart';
import 'entries5.dart';
import 'cancellation2.dart';

part 'data302.g.dart';

@JsonSerializable()
class Data302 {
  const Data302({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data302.fromJson(Map<String, Object?> json) =>
      _$Data302FromJson(json);

  final Event4 event;
  final Summary12 summary;
  final List<Rows13> rows;
  final List<Entries5> entries;
  final Cancellation2? cancellation;

  Map<String, Object?> toJson() => _$Data302ToJson(this);
}
