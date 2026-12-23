// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'event.dart';
import 'summary11.dart';
import 'rows10.dart';
import 'entries4.dart';
import 'cancellation.dart';

part 'data281.g.dart';

@JsonSerializable()
class Data281 {
  const Data281({
    required this.event,
    required this.summary,
    required this.rows,
    required this.entries,
    required this.cancellation,
  });

  factory Data281.fromJson(Map<String, Object?> json) =>
      _$Data281FromJson(json);

  final Event event;
  final Summary11 summary;
  final List<Rows10> rows;
  final List<Entries4> entries;
  final Cancellation? cancellation;

  Map<String, Object?> toJson() => _$Data281ToJson(this);
}
