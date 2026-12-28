// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data506.dart';

part 'get_v1_staff_app_bootstrap_response.g.dart';

@JsonSerializable()
class GetV1StaffAppBootstrapResponse {
  const GetV1StaffAppBootstrapResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1StaffAppBootstrapResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1StaffAppBootstrapResponseFromJson(json);

  final bool success;
  final String message;
  final Data506 data;

  Map<String, Object?> toJson() => _$GetV1StaffAppBootstrapResponseToJson(this);
}
