// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'pickup5.g.dart';

@JsonSerializable()
class Pickup5 {
  const Pickup5({
    required this.branchName,
    required this.address,
    required this.phone,
    required this.lat,
    required this.lng,
  });

  factory Pickup5.fromJson(Map<String, Object?> json) =>
      _$Pickup5FromJson(json);

  @JsonKey(name: 'branch_name')
  final String branchName;
  final String? address;
  final String? phone;
  final num? lat;
  final num? lng;

  Map<String, Object?> toJson() => _$Pickup5ToJson(this);
}
