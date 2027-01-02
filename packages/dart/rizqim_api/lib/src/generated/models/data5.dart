// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'store_format.dart';
import 'district4.dart';
import 'agent_place_step.dart';
import 'menu2.dart';
import 'work2.dart';
import 'consent2.dart';
import 'missing2.dart';
import 'checks2.dart';
import 'events2.dart';

part 'data5.g.dart';

@JsonSerializable()
class Data5 {
  const Data5({
    required this.submittedAt,
    required this.name,
    required this.kind,
    required this.kindLabel,
    required this.address,
    required this.district,
    required this.lat,
    required this.lng,
    required this.step,
    required this.stepLabel,
    required this.reservedUntil,
    required this.uuid,
    required this.returnedAt,
    required this.returnReason,
    required this.updatedAt,
    required this.version,
    required this.editable,
    required this.ownerName,
    required this.ownerPhone,
    required this.tin,
    required this.menu,
    required this.createdAt,
    required this.photoAt,
    required this.standPhotoAt,
    required this.consent,
    required this.missing,
    required this.checks,
    required this.callPhone,
    required this.posWanted,
    required this.fromSite,
    required this.contacted,
    required this.dueOn,
    required this.events,
    required this.work,
  });

  factory Data5.fromJson(Map<String, Object?> json) => _$Data5FromJson(json);

  final String uuid;
  final String name;
  final StoreFormat kind;
  @JsonKey(name: 'kind_label')
  final String kindLabel;
  final String? address;
  final District4? district;
  final num? lat;
  final num? lng;
  final AgentPlaceStep step;
  @JsonKey(name: 'step_label')
  final String stepLabel;
  @JsonKey(name: 'reserved_until')
  final String? reservedUntil;
  @JsonKey(name: 'submitted_at')
  final String? submittedAt;
  @JsonKey(name: 'returned_at')
  final String? returnedAt;
  @JsonKey(name: 'return_reason')
  final String? returnReason;
  @JsonKey(name: 'updated_at')
  final String? updatedAt;
  final int version;
  final bool editable;
  @JsonKey(name: 'owner_name')
  final String? ownerName;
  @JsonKey(name: 'owner_phone')
  final String? ownerPhone;
  final String? tin;
  final List<Menu2> menu;
  final Work2? work;
  @JsonKey(name: 'photo_at')
  final String? photoAt;
  @JsonKey(name: 'stand_photo_at')
  final String? standPhotoAt;
  final Consent2 consent;
  final List<Missing2> missing;
  final Checks2? checks;
  @JsonKey(name: 'call_phone')
  final String? callPhone;
  @JsonKey(name: 'pos_wanted')
  final bool posWanted;
  @JsonKey(name: 'from_site')
  final bool fromSite;
  final bool contacted;
  @JsonKey(name: 'due_on')
  final String? dueOn;
  final List<Events2> events;
  @JsonKey(name: 'created_at')
  final String? createdAt;

  Map<String, Object?> toJson() => _$Data5ToJson(this);
}
