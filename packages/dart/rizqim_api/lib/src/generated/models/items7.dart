// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'combo2.dart';

part 'items7.g.dart';

@JsonSerializable()
class Items7 {
  const Items7({
    required this.variantId,
    required this.quantity,
    this.modifiers,
    this.combo,
  });

  factory Items7.fromJson(Map<String, Object?> json) => _$Items7FromJson(json);

  @JsonKey(name: 'variant_id')
  final String variantId;
  final num quantity;
  final List<String>? modifiers;
  final List<Combo2>? combo;

  Map<String, Object?> toJson() => _$Items7ToJson(this);
}
