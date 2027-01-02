// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'texts.g.dart';

@JsonSerializable()
class Texts {
  const Texts({
    required this.minDishes,
    required this.payText,
    required this.officeContact,
  });

  factory Texts.fromJson(Map<String, Object?> json) => _$TextsFromJson(json);

  @JsonKey(name: 'min_dishes')
  final int? minDishes;
  @JsonKey(name: 'pay_text')
  final String? payText;
  @JsonKey(name: 'office_contact')
  final String? officeContact;

  Map<String, Object?> toJson() => _$TextsToJson(this);
}
