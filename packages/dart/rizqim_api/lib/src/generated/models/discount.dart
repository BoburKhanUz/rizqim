// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'discount.g.dart';

@JsonSerializable()
class Discount {
  const Discount({required this.before, required this.after});

  factory Discount.fromJson(Map<String, Object?> json) =>
      _$DiscountFromJson(json);

  final String before;
  final String after;

  Map<String, Object?> toJson() => _$DiscountToJson(this);
}
