// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count9.dart';
import 'rows9.dart';
import 'totals8.dart';

part 'data270.g.dart';

@JsonSerializable()
class Data270 {
  const Data270({
    required this.count,
    required this.seesMoney,
    required this.rows,
    this.totals,
  });

  factory Data270.fromJson(Map<String, Object?> json) =>
      _$Data270FromJson(json);

  final Count9 count;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final List<Rows9> rows;
  final Totals8? totals;

  Map<String, Object?> toJson() => _$Data270ToJson(this);
}
