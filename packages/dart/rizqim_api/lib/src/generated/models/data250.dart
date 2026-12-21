// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event.dart';
import 'summary7.dart';
import 'rows7.dart';
import 'entries4.dart';
import 'cancellation.dart';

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

  final Event event;
  final Summary7 summary;
  final List<Rows7> rows;
  final List<Entries4> entries;
  final Cancellation? cancellation;

  Map<String, Object?> toJson() => _$Data250ToJson(this);
}
