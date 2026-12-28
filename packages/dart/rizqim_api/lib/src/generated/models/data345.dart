// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event6.dart';
import 'summary14.dart';
import 'rows16.dart';
import 'entries7.dart';
import 'cancellation4.dart';

part 'data345.g.dart';

@JsonSerializable()
class Data345 {
  const Data345({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data345.fromJson(Map<String, Object?> json) =>
      _$Data345FromJson(json);

  final Event6 event;
  final Summary14 summary;
  final List<Rows16> rows;
  final List<Entries7> entries;
  final Cancellation4? cancellation;

  Map<String, Object?> toJson() => _$Data345ToJson(this);
}
