// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data29.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data29 _$Data29FromJson(Map<String, dynamic> json) => Data29(
  token: json['token'] as String,
  syncKey: json['sync_key'] == null
      ? null
      : SyncKey.fromJson(json['sync_key'] as Map<String, dynamic>),
  device: Device10.fromJson(json['device'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store2.fromJson(json['store'] as Map<String, dynamic>),
  branch: json['branch'] == null
      ? null
      : Branch3.fromJson(json['branch'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data29ToJson(Data29 instance) => <String, dynamic>{
  'token': instance.token,
  'sync_key': instance.syncKey,
  'device': instance.device,
  'store': instance.store,
  'branch': instance.branch,
};
