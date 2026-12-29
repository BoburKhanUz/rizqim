// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device29.dart';
import 'store8.dart';
import 'branch23.dart';
import 'branches8.dart';
import 'app_release.dart';

part 'data537.g.dart';

@JsonSerializable()
class Data537 {
  const Data537({
    required this.device,
    required this.store,
    required this.branch,
    required this.branches,
    required this.appRelease,
  });

  factory Data537.fromJson(Map<String, Object?> json) =>
      _$Data537FromJson(json);

  final Device29 device;
  final Store8? store;
  final Branch23? branch;
  final List<Branches8> branches;
  @JsonKey(name: 'app_release')
  final AppRelease? appRelease;

  Map<String, Object?> toJson() => _$Data537ToJson(this);
}
