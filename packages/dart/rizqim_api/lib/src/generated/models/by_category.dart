// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'by_category.g.dart';

@JsonSerializable()
class ByCategory {
  const ByCategory({
    required this.type,
    required this.category,
    required this.amount,
  });

  factory ByCategory.fromJson(Map<String, Object?> json) =>
      _$ByCategoryFromJson(json);

  final String type;
  final String? category;
  final String amount;

  Map<String, Object?> toJson() => _$ByCategoryToJson(this);
}
