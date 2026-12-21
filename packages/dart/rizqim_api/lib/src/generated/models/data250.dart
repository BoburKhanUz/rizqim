// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event5.dart';
import 'summary9.dart';
import 'rows10.dart';
import 'entries6.dart';
import 'cancellation3.dart';

part 'data250.g.dart';

@JsonSerializable()
class Data250 {
  const Data250({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data250.fromJson(Map<String, Object?> json) =>
      _$Data250FromJson(json);

  final Event5 event;
  final Summary9 summary;
  final List<Rows10> rows;
  final List<Entries6> entries;
  final Cancellation3? cancellation;

  Map<String, Object?> toJson() => _$Data250ToJson(this);
}
