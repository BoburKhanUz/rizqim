// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'uncosted.g.dart';

@JsonSerializable()
class Uncosted {
  const Uncosted({
    required this.noRecipe,
    required this.priceMissing,
    required this.pending,
  });

  factory Uncosted.fromJson(Map<String, Object?> json) =>
      _$UncostedFromJson(json);

  @JsonKey(name: 'no_recipe')
  final String noRecipe;
  @JsonKey(name: 'price_missing')
  final String priceMissing;
  final String pending;

  Map<String, Object?> toJson() => _$UncostedToJson(this);
}
