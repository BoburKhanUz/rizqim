// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lost.dart';
import 'discount.dart';

part 'data472.g.dart';

@JsonSerializable()
class Data472 {
  const Data472({
    required this.totalBefore,
    required this.totalAfter,
    required this.lost,
    required this.discount,
  });

  factory Data472.fromJson(Map<String, Object?> json) =>
      _$Data472FromJson(json);

  @JsonKey(name: 'total_before')
  final String totalBefore;
  @JsonKey(name: 'total_after')
  final String totalAfter;
  final Lost lost;
  final Discount discount;

  Map<String, Object?> toJson() => _$Data472ToJson(this);
}
