// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'subscriptions3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Subscriptions3 _$Subscriptions3FromJson(Map<String, dynamic> json) =>
    Subscriptions3(
      branchId: (json['branch_id'] as num?)?.toInt(),
      mode: json['mode'] == null
          ? null
          : OrderAlertMode.fromJson(json['mode'] as String),
    );

Map<String, dynamic> _$Subscriptions3ToJson(Subscriptions3 instance) =>
    <String, dynamic>{'branch_id': instance.branchId, 'mode': instance.mode};
