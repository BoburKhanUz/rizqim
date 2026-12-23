// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event6.dart';
import 'summary14.dart';
import 'rows15.dart';
import 'entries7.dart';
import 'cancellation4.dart';

part 'data288.g.dart';

@JsonSerializable()
class Data288 {
  const Data288({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data288.fromJson(Map<String, Object?> json) =>
      _$Data288FromJson(json);

  final Event6 event;
  final Summary14 summary;
  final List<Rows15> rows;
  final List<Entries7> entries;
  final Cancellation4? cancellation;

  Map<String, Object?> toJson() => _$Data288ToJson(this);
}
