// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'waived.dart';

part 'lost.g.dart';

@JsonSerializable()
class Lost {
  const Lost({
    required this.discount,
    required this.discountReason,
    required this.waived,
  });

  factory Lost.fromJson(Map<String, Object?> json) => _$LostFromJson(json);

  final String discount;
  @JsonKey(name: 'discount_reason')
  final String? discountReason;
  final List<Waived> waived;

  Map<String, Object?> toJson() => _$LostToJson(this);
}
