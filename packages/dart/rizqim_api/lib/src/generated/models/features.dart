// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'features.g.dart';

@JsonSerializable()
class Features {
  const Features({required this.courierApp});

  factory Features.fromJson(Map<String, Object?> json) =>
      _$FeaturesFromJson(json);

  @JsonKey(name: 'courier_app')
  final bool courierApp;

  Map<String, Object?> toJson() => _$FeaturesToJson(this);
}
