// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event6.dart';
import 'summary13.dart';
import 'rows15.dart';
import 'entries7.dart';
import 'cancellation4.dart';

part 'data281.g.dart';

@JsonSerializable()
class Data281 {
  const Data281({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data281.fromJson(Map<String, Object?> json) =>
      _$Data281FromJson(json);

  final Event6 event;
  final Summary13 summary;
  final List<Rows15> rows;
  final List<Entries7> entries;
  final Cancellation4? cancellation;

  Map<String, Object?> toJson() => _$Data281ToJson(this);
}
