// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event6.dart';
import 'summary11.dart';
import 'rows12.dart';
import 'entries7.dart';
import 'cancellation4.dart';

part 'data263.g.dart';

@JsonSerializable()
class Data263 {
  const Data263({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data263.fromJson(Map<String, Object?> json) =>
      _$Data263FromJson(json);

  final Event6 event;
  final Summary11 summary;
  final List<Rows12> rows;
  final List<Entries7> entries;
  final Cancellation4? cancellation;

  Map<String, Object?> toJson() => _$Data263ToJson(this);
}
