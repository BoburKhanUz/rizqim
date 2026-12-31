// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'dishes4.dart';
import 'batches4.dart';

part 'data361.g.dart';

@JsonSerializable()
class Data361 {
  const Data361({
    required this.branchId,
    required this.seesMoney,
    required this.from,
    required this.to,
    required this.storeHasRecipes,
    required this.dishes,
    required this.batches,
  });

  factory Data361.fromJson(Map<String, Object?> json) =>
      _$Data361FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final String from;
  final String to;
  @JsonKey(name: 'store_has_recipes')
  final bool storeHasRecipes;
  final List<Dishes4> dishes;
  final List<Batches4> batches;

  Map<String, Object?> toJson() => _$Data361ToJson(this);
}
