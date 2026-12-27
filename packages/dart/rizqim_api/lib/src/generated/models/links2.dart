// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'links2.g.dart';

@JsonSerializable()
class Links2 {
  const Links2({required this.productId, this.isCritical});

  factory Links2.fromJson(Map<String, Object?> json) => _$Links2FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'is_critical')
  final bool? isCritical;

  Map<String, Object?> toJson() => _$Links2ToJson(this);
}
