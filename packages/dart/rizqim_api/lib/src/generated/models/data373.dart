// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event5.dart';
import 'summary13.dart';
import 'rows14.dart';
import 'entries8.dart';
import 'cancellation3.dart';

part 'data373.g.dart';

@JsonSerializable()
class Data373 {
  const Data373({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data373.fromJson(Map<String, Object?> json) =>
      _$Data373FromJson(json);

  final Event5 event;
  final Summary13 summary;
  final List<Rows14> rows;
  final List<Entries8> entries;
  final Cancellation3? cancellation;

  Map<String, Object?> toJson() => _$Data373ToJson(this);
}
