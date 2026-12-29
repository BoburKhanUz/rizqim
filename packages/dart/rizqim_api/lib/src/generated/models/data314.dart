// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count2.dart';
import 'lines23.dart';
import 'ingredients5.dart';

part 'data314.g.dart';

@JsonSerializable()
class Data314 {
  const Data314({
    required this.count,
    required this.lines,
    required this.ingredients,
  });

  factory Data314.fromJson(Map<String, Object?> json) =>
      _$Data314FromJson(json);

  final Count2 count;
  final List<Lines23> lines;
  final List<Ingredients5> ingredients;

  Map<String, Object?> toJson() => _$Data314ToJson(this);
}
