// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count2.dart';
import 'lines25.dart';
import 'ingredients5.dart';

part 'data337.g.dart';

@JsonSerializable()
class Data337 {
  const Data337({
    required this.count,
    required this.lines,
    required this.ingredients,
  });

  factory Data337.fromJson(Map<String, Object?> json) =>
      _$Data337FromJson(json);

  final Count2 count;
  final List<Lines25> lines;
  final List<Ingredients5> ingredients;

  Map<String, Object?> toJson() => _$Data337ToJson(this);
}
