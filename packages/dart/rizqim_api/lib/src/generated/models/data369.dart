// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event6.dart';
import 'summary14.dart';
import 'rows16.dart';
import 'entries9.dart';
import 'cancellation4.dart';

part 'data369.g.dart';

@JsonSerializable()
class Data369 {
  const Data369({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data369.fromJson(Map<String, Object?> json) =>
      _$Data369FromJson(json);

  final Event6 event;
  final Summary14 summary;
  final List<Rows16> rows;
  final List<Entries9> entries;
  final Cancellation4? cancellation;

  Map<String, Object?> toJson() => _$Data369ToJson(this);
}
