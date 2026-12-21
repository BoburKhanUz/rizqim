// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event6.dart';
import 'summary9.dart';
import 'rows12.dart';
import 'entries7.dart';
import 'cancellation4.dart';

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

  final Event6 event;
  final Summary9 summary;
  final List<Rows12> rows;
  final List<Entries7> entries;
  final Cancellation4? cancellation;

  Map<String, Object?> toJson() => _$Data250ToJson(this);
}
