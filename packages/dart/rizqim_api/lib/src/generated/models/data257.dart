// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event6.dart';
import 'summary10.dart';
import 'rows12.dart';
import 'entries7.dart';
import 'cancellation4.dart';

part 'data257.g.dart';

@JsonSerializable()
class Data257 {
  const Data257({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data257.fromJson(Map<String, Object?> json) =>
      _$Data257FromJson(json);

  final Event6 event;
  final Summary10 summary;
  final List<Rows12> rows;
  final List<Entries7> entries;
  final Cancellation4? cancellation;

  Map<String, Object?> toJson() => _$Data257ToJson(this);
}
