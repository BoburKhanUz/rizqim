// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event.dart';
import 'summary8.dart';
import 'rows7.dart';
import 'entries4.dart';
import 'cancellation.dart';

part 'data256.g.dart';

@JsonSerializable()
class Data256 {
  const Data256({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data256.fromJson(Map<String, Object?> json) =>
      _$Data256FromJson(json);

  final Event event;
  final Summary8 summary;
  final List<Rows7> rows;
  final List<Entries4> entries;
  final Cancellation? cancellation;

  Map<String, Object?> toJson() => _$Data256ToJson(this);
}
