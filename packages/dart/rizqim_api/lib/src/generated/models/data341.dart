// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event5.dart';
import 'summary13.dart';
import 'rows14.dart';
import 'entries6.dart';
import 'cancellation3.dart';

part 'data341.g.dart';

@JsonSerializable()
class Data341 {
  const Data341({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data341.fromJson(Map<String, Object?> json) =>
      _$Data341FromJson(json);

  final Event5 event;
  final Summary13 summary;
  final List<Rows14> rows;
  final List<Entries6> entries;
  final Cancellation3? cancellation;

  Map<String, Object?> toJson() => _$Data341ToJson(this);
}
