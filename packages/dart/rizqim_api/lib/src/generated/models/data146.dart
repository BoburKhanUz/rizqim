// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'prices3.dart';
import 'rows2.dart';
import 'modifiers5.dart';
import 'summary3.dart';

part 'data146.g.dart';

@JsonSerializable()
class Data146 {
  const Data146({
    required this.prices,
    required this.rows,
    required this.modifiers,
    required this.summary,
  });

  factory Data146.fromJson(Map<String, Object?> json) =>
      _$Data146FromJson(json);

  final List<Prices3> prices;
  final List<Rows2> rows;
  final List<Modifiers5> modifiers;
  final Summary3 summary;

  Map<String, Object?> toJson() => _$Data146ToJson(this);
}
