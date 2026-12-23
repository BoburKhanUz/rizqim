// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event4.dart';
import 'summary12.dart';
import 'rows12.dart';
import 'entries5.dart';
import 'cancellation2.dart';

part 'data286.g.dart';

@JsonSerializable()
class Data286 {
  const Data286({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data286.fromJson(Map<String, Object?> json) =>
      _$Data286FromJson(json);

  final Event4 event;
  final Summary12 summary;
  final List<Rows12> rows;
  final List<Entries5> entries;
  final Cancellation2? cancellation;

  Map<String, Object?> toJson() => _$Data286ToJson(this);
}
