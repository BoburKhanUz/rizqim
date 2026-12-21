// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event4.dart';
import 'summary9.dart';
import 'rows9.dart';
import 'entries5.dart';
import 'cancellation2.dart';

part 'data260.g.dart';

@JsonSerializable()
class Data260 {
  const Data260({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data260.fromJson(Map<String, Object?> json) =>
      _$Data260FromJson(json);

  final Event4 event;
  final Summary9 summary;
  final List<Rows9> rows;
  final List<Entries5> entries;
  final Cancellation2? cancellation;

  Map<String, Object?> toJson() => _$Data260ToJson(this);
}
