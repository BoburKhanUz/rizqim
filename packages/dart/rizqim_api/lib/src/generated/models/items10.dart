// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'combo2.dart';

part 'items10.g.dart';

@JsonSerializable()
class Items10 {
  const Items10({
    required this.variantId,
    required this.quantity,
    this.modifiers,
    this.combo,
  });

  factory Items10.fromJson(Map<String, Object?> json) =>
      _$Items10FromJson(json);

  @JsonKey(name: 'variant_id')
  final String variantId;
  final num quantity;
  final List<String>? modifiers;
  final List<Combo2>? combo;

  Map<String, Object?> toJson() => _$Items10ToJson(this);
}
