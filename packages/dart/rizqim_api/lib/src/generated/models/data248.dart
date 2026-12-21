// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event4.dart';
import 'summary7.dart';
import 'rows9.dart';
import 'entries5.dart';
import 'cancellation2.dart';

part 'data248.g.dart';

@JsonSerializable()
class Data248 {
  const Data248({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data248.fromJson(Map<String, Object?> json) =>
      _$Data248FromJson(json);

  final Event4 event;
  final Summary7 summary;
  final List<Rows9> rows;
  final List<Entries5> entries;
  final Cancellation2? cancellation;

  Map<String, Object?> toJson() => _$Data248ToJson(this);
}
